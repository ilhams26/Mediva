<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menangani penyimpanan gambar upload (Obat, Avatar, & Resep) secara aman:
 * - Hanya menerima JPG, JPEG, PNG berdasarkan header biner gambar asli (`getimagesize`)
 * - Membatasi ukuran file maksimal 2 MB
 * - Menyimpan dengan nama acak UUID dan ekstensi kanonis dari hasil inspeksi biner
 * - Memisahkan penyimpanan publik (`obat`, `avatar`) dan privat (`resep`)
 */
class SecureImageUploadService
{
    public const MAX_BYTES = 2097152; // 2 MB

    public const DISK_PUBLIC = 'public';

    public const DISK_PRIVATE = 'private';

    private const ALLOWED_FOLDERS = ['obat', 'resep', 'avatar'];

    private const PRIVATE_FOLDERS = ['resep'];

    private const PROTECTED_PATHS = [
        'storage/resep/resep-dummy-amoxicillin.png',
        'private/resep/resep-dummy-amoxicillin.png',
    ];

    /**
     * Tentukan disk penyimpanan berdasarkan jenis folder upload.
     * - `resep` disimpan di disk `private` (di luar public storage / symlink).
     * - `obat` dan `avatar` tetap di disk `public`.
     */
    public function diskForFolder(string $folder): string
    {
        $cleanFolder = trim($folder, '/');

        return in_array($cleanFolder, self::PRIVATE_FOLDERS, true)
            ? self::DISK_PRIVATE
            : self::DISK_PUBLIC;
    }

    /**
     * Validasi dan simpan file gambar yang diunggah ke disk yang sesuai (`private` untuk resep, `public` untuk lainnya).
     *
     * @throws ValidationException
     */
    public function storeUploadedImage(UploadedFile $file, string $folder): string
    {
        $cleanFolder = trim($folder, '/');
        if (! in_array($cleanFolder, self::ALLOWED_FOLDERS, true)) {
            throw new \InvalidArgumentException('Folder upload tidak valid.');
        }

        if (! $file->isValid()) {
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

        if ($imageInfo === false || ! isset($imageInfo[2])) {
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

        $disk = $this->diskForFolder($cleanFolder);
        $filename = Str::uuid()->toString().'.'.$canonicalExt;
        $storedRelative = $file->storeAs($cleanFolder, $filename, $disk);

        if ($storedRelative === false) {
            throw ValidationException::withMessages([
                'file' => ['Gagal menyimpan gambar ke penyimpanan server.'],
            ]);
        }

        $prefix = $disk === self::DISK_PRIVATE ? 'private/' : 'storage/';

        return $prefix.ltrim($storedRelative, '/');
    }

    /**
     * Hapus gambar lama secara aman jika berada di direktori upload yang diizinkan.
     */
    public function deleteStoredImage(?string $storedPath): void
    {
        if (! $storedPath || ! is_string($storedPath)) {
            return;
        }

        $normalized = ltrim(str_replace('\\', '/', trim($storedPath)), '/');
        if (str_contains($normalized, "\0") || str_contains($normalized, '..') || in_array($normalized, self::PROTECTED_PATHS, true)) {
            return;
        }

        if (str_starts_with($normalized, 'private/resep/')) {
            $diskRelative = substr($normalized, strlen('private/'));
            if ($diskRelative !== false && $diskRelative !== '' && Storage::disk(self::DISK_PRIVATE)->exists($diskRelative)) {
                Storage::disk(self::DISK_PRIVATE)->delete($diskRelative);
            }

            return;
        }

        if (
            ! str_starts_with($normalized, 'storage/obat/') &&
            ! str_starts_with($normalized, 'storage/resep/') &&
            ! str_starts_with($normalized, 'storage/avatar/')
        ) {
            return;
        }

        $diskRelative = substr($normalized, strlen('storage/'));
        if ($diskRelative !== false && $diskRelative !== '' && Storage::disk(self::DISK_PUBLIC)->exists($diskRelative)) {
            Storage::disk(self::DISK_PUBLIC)->delete($diskRelative);
        }
    }

    /**
     * Resolusi aman file foto resep dari database tanpa menerima path bebas dari client.
     * Mendukung path baru `private/resep/...` dan fallback sementara untuk path lama `storage/resep/...`
     * selama proses migrasi file lama berlangsung.
     *
     * @return array{disk: string, relative_path: string, full_path: string, mime: string, extension: string}|null
     */
    public function resolvePrivatePrescriptionFile(?string $storedPath): ?array
    {
        if (! $storedPath || ! is_string($storedPath)) {
            return null;
        }

        $trimmed = trim($storedPath);
        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            return null;
        }

        if (preg_match('/^(https?:|data:)/i', $trimmed)) {
            return null;
        }

        $normalized = ltrim(str_replace('\\', '/', $trimmed), '/');
        if (
            str_contains($normalized, '..') ||
            str_contains($normalized, './') ||
            str_contains($normalized, '//')
        ) {
            return null;
        }

        $disk = null;
        $relativePath = null;

        if (preg_match('#^private/(resep/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png))$#i', $normalized, $matches)) {
            $disk = self::DISK_PRIVATE;
            $relativePath = $matches[1];
        } elseif (preg_match('#^storage/(resep/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png))$#i', $normalized, $matches)) {
            $disk = self::DISK_PUBLIC;
            $relativePath = $matches[1];
        } else {
            return null;
        }

        $storage = Storage::disk($disk);
        if (! $storage->exists($relativePath)) {
            return null;
        }

        $fullPath = $storage->path($relativePath);
        $realRoot = realpath($storage->path('resep'));
        $realFile = realpath($fullPath);

        if ($realRoot === false || $realFile === false) {
            return null;
        }

        $rootPrefix = rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! str_starts_with($realFile, $rootPrefix)) {
            return null;
        }

        $imageInfo = @getimagesize($realFile);
        $resolvedType = match ($imageInfo[2] ?? null) {
            IMAGETYPE_JPEG => ['mime' => 'image/jpeg', 'extension' => 'jpg'],
            IMAGETYPE_PNG => ['mime' => 'image/png', 'extension' => 'png'],
            default => null,
        };

        if ($resolvedType === null) {
            return null;
        }

        return [
            'disk' => $disk,
            'relative_path' => $relativePath,
            'full_path' => $realFile,
            'mime' => $resolvedType['mime'],
            'extension' => $resolvedType['extension'],
        ];
    }

    /**
     * Bangun origin URL penuh berdasarkan request aktif dengan memperhatikan proxy HTTPS.
     */
    private static function resolveBaseUrl(?Request $request = null): string
    {
        $baseUrl = $request?->getSchemeAndHttpHost() ?: rtrim((string) config('app.url', 'http://localhost:8000'), '/');

        if ($request !== null) {
            $forwardedProto = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto', ''))[0]));
            if ($forwardedProto === 'https' && str_starts_with($baseUrl, 'http://')) {
                $baseUrl = 'https://'.substr($baseUrl, 7);
            }
        }

        return rtrim($baseUrl, '/');
    }

    /**
     * Bangun URL endpoint terproteksi untuk membaca foto resep melalui autentikasi Sanctum.
     */
    public static function toProtectedResepPhotoUrl(int $resepId, ?Request $request = null): string
    {
        return self::resolveBaseUrl($request).'/api/resep/'.$resepId.'/foto';
    }

    /**
     * Ubah path relatif `storage/...` menjadi URL penuh sesuai host request aktif.
     */
    public static function toPublicUrl(?string $path, ?Request $request = null): ?string
    {
        if (! $path || ! is_string($path)) {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(https?:\/\/|data:image\/)/i', $trimmed)) {
            return $trimmed;
        }

        return self::resolveBaseUrl($request).'/'.ltrim($trimmed, '/');
    }
}
