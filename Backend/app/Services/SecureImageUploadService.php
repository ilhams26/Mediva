<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menangani penyimpanan gambar upload (Obat & Resep) secara aman:
 * - Hanya menerima JPG, JPEG, PNG berdasarkan header biner gambar asli (`getimagesize`)
 * - Membatasi ukuran file maksimal 2 MB
 * - Menyimpan dengan nama acak UUID dan ekstensi kanonis dari hasil inspeksi biner
 */
class SecureImageUploadService
{
    public const MAX_BYTES = 2097152; // 2 MB

    private const ALLOWED_FOLDERS = ['obat', 'resep', 'avatar'];

    private const PROTECTED_PATHS = [
        'storage/resep/resep-dummy-amoxicillin.png',
    ];

    /**
     * Validasi dan simpan file gambar yang diunggah ke disk public.
     *
     * @throws ValidationException
     */
    public function storeUploadedImage(UploadedFile $file, string $folder): string
    {
        $cleanFolder = trim($folder, '/');
        if (!in_array($cleanFolder, self::ALLOWED_FOLDERS, true)) {
            throw new \InvalidArgumentException('Folder upload tidak valid.');
        }

        if (!$file->isValid()) {
            throw ValidationException::withMessages([
                'file' => ['File gambar gagal diunggah. Silakan coba lagi.'],
            ]);
        }

        $size = $file->getSize();
        if ($size === false || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran gambar maksimal 2 MB.'],
            ]);
        }

        $realPath = $file->getRealPath();
        $imageInfo = $realPath ? @getimagesize($realPath) : false;

        if ($imageInfo === false || !isset($imageInfo[2])) {
            throw ValidationException::withMessages([
                'file' => ['File bukan gambar valid. Hanya format JPG, JPEG, atau PNG yang diizinkan.'],
            ]);
        }

        $canonicalExt = match ($imageInfo[2]) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            default => null,
        };

        if ($canonicalExt === null) {
            throw ValidationException::withMessages([
                'file' => ['Format gambar tidak diizinkan. Hanya JPG, JPEG, atau PNG yang diperbolehkan.'],
            ]);
        }

        $filename = Str::uuid()->toString() . '.' . $canonicalExt;
        $storedRelative = $file->storeAs($cleanFolder, $filename, 'public');

        if ($storedRelative === false) {
            throw ValidationException::withMessages([
                'file' => ['Gagal menyimpan gambar ke penyimpanan server.'],
            ]);
        }

        return 'storage/' . ltrim($storedRelative, '/');
    }

    /**
     * Hapus gambar lama secara aman jika berada di direktori upload yang diizinkan.
     */
    public function deleteStoredImage(?string $storedPath): void
    {
        if (!$storedPath || !is_string($storedPath)) {
            return;
        }

        $normalized = ltrim(str_replace('\\', '/', trim($storedPath)), '/');
        if (str_contains($normalized, '..') || in_array($normalized, self::PROTECTED_PATHS, true)) {
            return;
        }

        if (
            !str_starts_with($normalized, 'storage/obat/') &&
            !str_starts_with($normalized, 'storage/resep/') &&
            !str_starts_with($normalized, 'storage/avatar/')
        ) {
            return;
        }

        $diskRelative = substr($normalized, strlen('storage/'));
        if ($diskRelative !== false && $diskRelative !== '' && Storage::disk('public')->exists($diskRelative)) {
            Storage::disk('public')->delete($diskRelative);
        }
    }

    /**
     * Ubah path relatif `storage/...` menjadi URL penuh sesuai host request aktif.
     */
    public static function toPublicUrl(?string $path, ?Request $request = null): ?string
    {
        if (!$path || !is_string($path)) {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(https?:\/\/|data:image\/)/i', $trimmed)) {
            return $trimmed;
        }

        $baseUrl = $request?->getSchemeAndHttpHost() ?: rtrim((string) config('app.url', 'http://localhost:8000'), '/');

        if ($request !== null) {
            $forwardedProto = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto', ''))[0]));
            if ($forwardedProto === 'https' && str_starts_with($baseUrl, 'http://')) {
                $baseUrl = 'https://' . substr($baseUrl, 7);
            }
        }

        return rtrim($baseUrl, '/') . '/' . ltrim($trimmed, '/');
    }
}
