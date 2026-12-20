<?php

namespace App\Console\Commands;

use App\Models\Resep;
use App\Services\SecureImageUploadService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MigrateResepPhotosToPrivateCommand extends Command
{
    private const DUMMY_PUBLIC_PATH = 'storage/resep/resep-dummy-amoxicillin.png';

    protected $signature = 'resep:migrate-private-photos
        {--dry-run : Simulasi inventarisasi tanpa menyalin file atau mengubah database}
        {--delete-public : Hapus salinan lama di disk public setelah salinan private dan database terverifikasi}
        {--rollback : Kembalikan path DB private/resep/... ke storage/resep/... jika file backup masih ada di disk public}';

    protected $description = 'Migrasi aman file foto resep dokter lama dari disk public ke disk private tanpa menghapus backup secara otomatis.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $deletePublic = (bool) $this->option('delete-public');
        $rollback = (bool) $this->option('rollback');

        if ($rollback && $deletePublic) {
            $this->error('Opsi --rollback tidak boleh digabungkan dengan --delete-public.');

            return self::INVALID;
        }

        if ($rollback) {
            return $this->handleRollback($dryRun);
        }

        return $this->handleMigrate($dryRun, $deletePublic);
    }

    private function handleMigrate(bool $dryRun, bool $deletePublic): int
    {
        $publicDisk = Storage::disk(SecureImageUploadService::DISK_PUBLIC);
        $privateDisk = Storage::disk(SecureImageUploadService::DISK_PRIVATE);

        $stats = [
            'total' => 0,
            'already_private' => 0,
            'migrated' => 0,
            'would_migrate' => 0,
            'public_deleted' => 0,
            'missing' => 0,
            'failed' => 0,
            'skipped_other' => 0,
        ];
        $missingIds = [];
        $failedIds = [];

        $modeLabel = $dryRun ? 'DRY-RUN (tanpa salin file & ubah DB)' : 'AKTIF';
        $this->info("Memulai migrasi foto resep ke penyimpanan private [Mode: {$modeLabel}]...");

        Resep::query()->orderBy('id')->chunkById(100, function ($reseps) use (
            $dryRun,
            $deletePublic,
            $publicDisk,
            $privateDisk,
            &$stats,
            &$missingIds,
            &$failedIds
        ): void {
            foreach ($reseps as $resep) {
                $stats['total']++;
                $rawPath = trim((string) ($resep->foto_resep ?? ''));
                $normalized = ltrim(str_replace('\\', '/', $rawPath), '/');

                if ($normalized === '' || str_contains($normalized, "\0") || str_contains($normalized, '..')) {
                    $stats['skipped_other']++;

                    continue;
                }

                if (preg_match('#^private/(resep/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png))$#i', $normalized, $matches)) {
                    $relPath = $matches[1];
                    if ($privateDisk->exists($relPath)) {
                        $stats['already_private']++;
                    } else {
                        $stats['missing']++;
                        $missingIds[] = (int) $resep->id;
                    }

                    continue;
                }

                if (! preg_match('#^storage/(resep/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png))$#i', $normalized, $matches)) {
                    $stats['skipped_other']++;

                    continue;
                }

                $relPath = $matches[1];
                $existsOnPublic = $publicDisk->exists($relPath);
                $existsOnPrivate = $privateDisk->exists($relPath);

                if (! $existsOnPublic && ! $existsOnPrivate) {
                    $stats['missing']++;
                    $missingIds[] = (int) $resep->id;

                    continue;
                }

                if ($dryRun) {
                    $stats['would_migrate']++;

                    continue;
                }

                try {
                    if (! $existsOnPrivate) {
                        $bytes = $publicDisk->get($relPath);
                        if ($bytes === null || $bytes === '') {
                            $stats['failed']++;
                            $failedIds[] = (int) $resep->id;

                            continue;
                        }

                        $written = $privateDisk->put($relPath, $bytes, 'private');
                        if (! $written || ! $privateDisk->exists($relPath)) {
                            $stats['failed']++;
                            $failedIds[] = (int) $resep->id;

                            continue;
                        }

                        $sourceSize = strlen($bytes);
                        $targetSize = (int) $privateDisk->size($relPath);
                        if ($targetSize !== $sourceSize) {
                            $stats['failed']++;
                            $failedIds[] = (int) $resep->id;

                            continue;
                        }
                    }

                    $privateFullPath = $privateDisk->path($relPath);
                    $imageInfo = @getimagesize($privateFullPath);
                    if (! in_array($imageInfo[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                        $stats['failed']++;
                        $failedIds[] = (int) $resep->id;

                        continue;
                    }

                    // Perbarui path database HANYA setelah salinan private terverifikasi valid
                    $resep->foto_resep = 'private/'.$relPath;
                    $resep->save();
                    $stats['migrated']++;

                    if ($deletePublic && $existsOnPublic && $normalized !== self::DUMMY_PUBLIC_PATH) {
                        $publicDisk->delete($relPath);
                        $stats['public_deleted']++;
                    }
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $failedIds[] = (int) $resep->id;
                    $this->warn("Gagal memigrasi resep ID {$resep->id}: {$e->getMessage()}");
                }
            }
        }, 'id');

        $this->newLine();
        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Resep Diperiksa', (string) $stats['total']],
                ['Sudah di Private Storage', (string) $stats['already_private']],
                [$dryRun ? 'Target Akan Dimigrasi (Dry-Run)' : 'Berhasil Dimigrasi', (string) ($dryRun ? $stats['would_migrate'] : $stats['migrated'])],
                ['Salinan Public Dihapus', (string) $stats['public_deleted']],
                ['File Tidak Ditemukan (Missing)', (string) $stats['missing']],
                ['Gagal Diproses', (string) $stats['failed']],
                ['Format Lain / Dilewati', (string) $stats['skipped_other']],
            ]
        );

        if (! empty($missingIds)) {
            $this->warn('ID resep dengan file tidak ditemukan: '.implode(', ', $missingIds));
        }
        if (! empty($failedIds)) {
            $this->warn('ID resep yang gagal dimigrasi: '.implode(', ', $failedIds));
        }
        if (! $dryRun && ! $deletePublic && $stats['migrated'] > 0) {
            $this->info('Salinan lama pada disk public tetap dipertahankan sebagai backup. Setelah diverifikasi, hapus secara terpisah atau jalankan ulang dengan --delete-public.');
        }

        return $stats['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function handleRollback(bool $dryRun): int
    {
        $publicDisk = Storage::disk(SecureImageUploadService::DISK_PUBLIC);

        $stats = [
            'total' => 0,
            'restored' => 0,
            'would_restore' => 0,
            'missing_backup' => 0,
            'skipped' => 0,
        ];
        $missingBackupIds = [];

        $modeLabel = $dryRun ? 'ROLLBACK DRY-RUN' : 'ROLLBACK AKTIF';
        $this->info("Memulai {$modeLabel} path foto resep ke disk public...");

        Resep::query()->orderBy('id')->chunkById(100, function ($reseps) use (
            $dryRun,
            $publicDisk,
            &$stats,
            &$missingBackupIds
        ): void {
            foreach ($reseps as $resep) {
                $stats['total']++;
                $normalized = ltrim(str_replace('\\', '/', trim((string) ($resep->foto_resep ?? ''))), '/');

                if (! preg_match('#^private/(resep/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png))$#i', $normalized, $matches)) {
                    $stats['skipped']++;

                    continue;
                }

                $relPath = $matches[1];
                if (! $publicDisk->exists($relPath)) {
                    $stats['missing_backup']++;
                    $missingBackupIds[] = (int) $resep->id;

                    continue;
                }

                if ($dryRun) {
                    $stats['would_restore']++;

                    continue;
                }

                $resep->foto_resep = 'storage/'.$relPath;
                $resep->save();
                $stats['restored']++;
            }
        }, 'id');

        $this->newLine();
        $this->table(
            ['Metrik Rollback', 'Jumlah'],
            [
                ['Total Resep Diperiksa', (string) $stats['total']],
                [$dryRun ? 'Akan Dikembalikan (Dry-Run)' : 'Berhasil Dikembalikan ke Public Path', (string) ($dryRun ? $stats['would_restore'] : $stats['restored'])],
                ['Backup Public Tidak Tersedia', (string) $stats['missing_backup']],
                ['Dilewati', (string) $stats['skipped']],
            ]
        );

        if (! empty($missingBackupIds)) {
            $this->warn('ID resep tanpa backup di disk public: '.implode(', ', $missingBackupIds));
        }

        return self::SUCCESS;
    }
}
