<?php

namespace App\Console\Commands;

use App\Services\SemanticSearchService;
use Illuminate\Console\Command;

class SyncObatEmbeddingsCommand extends Command
{
<<<<<<< HEAD
    protected $signature = 'obat:sync-embeddings';

    protected $description = 'Generate dan sinkronisasi embedding pgvector untuk seluruh obat aktif.';

    public function handle(SemanticSearchService $semanticSearch): int
    {
        $this->info('Memulai sinkronisasi embedding obat aktif...');

        $result = $semanticSearch->syncAllActiveObats();

        $this->info("Selesai. Total: {$result['total']}, Berhasil: {$result['synced']}, Gagal: {$result['failed']}");
=======
    protected $signature = 'obat:sync-embeddings
        {--chunk= : Ukuran batch pemrosesan bertahap menggunakan chunkById (1-1000)}
        {--only-missing : Hanya proses obat aktif yang belum memiliki embedding}
        {--dry-run : Audit status embedding tanpa memanggil Gemini API atau menulis ke database}
        {--delay-ms= : Jeda dalam milidetik antar request ke Gemini Embedding API}';

    protected $description = 'Generate dan sinkronisasi embedding pgvector (768 dimensi) secara bertahap untuk seluruh obat aktif.';

    public function handle(SemanticSearchService $semanticSearch): int
    {
        if (! $semanticSearch->supportsEmbeddingStorage()) {
            $this->error('Driver database saat ini tidak mendukung tabel obat_embeddings.');

            return self::FAILURE;
        }

        $chunkOption = $this->option('chunk');
        $chunkSize = (int) config('services.gemini.sync_chunk_size', 100);
        if ($chunkOption !== null && $chunkOption !== '') {
            if (! ctype_digit((string) $chunkOption) || (int) $chunkOption < 1 || (int) $chunkOption > 1000) {
                $this->error('Opsi --chunk harus berupa bilangan bulat antara 1 sampai 1000.');

                return self::INVALID;
            }
            $chunkSize = (int) $chunkOption;
        }

        $delayOption = $this->option('delay-ms');
        $delayMs = (int) config('services.gemini.sync_delay_ms', 100);
        if ($delayOption !== null && $delayOption !== '') {
            if (! ctype_digit((string) $delayOption)) {
                $this->error('Opsi --delay-ms harus berupa bilangan bulat >= 0.');

                return self::INVALID;
            }
            $delayMs = (int) $delayOption;
        }

        $onlyMissing = (bool) $this->option('only-missing');
        $dryRun = (bool) $this->option('dry-run');

        $modeLabel = $dryRun ? 'DRY-RUN (tanpa pemanggilan API & tulis DB)' : 'AKTIF';
        $scopeLabel = $onlyMissing ? 'hanya embedding yang belum tersedia (missing)' : 'embedding missing + stale';

        $this->info(
            "Memulai sinkronisasi embedding obat aktif [Mode: {$modeLabel} | Cakupan: {$scopeLabel} | Chunk: {$chunkSize} | Model: {$semanticSearch->activeEmbeddingModel()}]..."
        );

        $result = $semanticSearch->syncAllActiveObats(
            [
                'chunk_size' => $chunkSize,
                'only_missing' => $onlyMissing,
                'dry_run' => $dryRun,
                'delay_ms' => $delayMs,
            ],
            function (array $progress) use ($dryRun): void {
                $actionText = $dryRun
                    ? "Akan disinkronkan: {$progress['would_sync']}"
                    : "Berhasil: {$progress['synced']}";

                $this->line(
                    "  [Chunk #{$progress['chunks_processed']}] Diperiksa: {$progress['total']} | {$actionText} | Dilewati: {$progress['skipped']} | Gagal: {$progress['failed']}"
                );
            }
        );

        $this->newLine();
        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Obat Aktif Diperiksa', (string) $result['total']],
                ['Embedding Valid (Terkini)', (string) $result['valid']],
                ['Embedding Belum Tersedia (Missing)', (string) $result['missing']],
                ['Embedding Kedaluwarsa (Stale)', (string) $result['stale']],
                [$dryRun ? 'Target Akan Disinkronkan (Dry-Run)' : 'Berhasil Disinkronkan', (string) ($dryRun ? $result['would_sync'] : $result['synced'])],
                ['Dilewati (Skipped)', (string) $result['skipped']],
                ['Gagal Diproses', (string) $result['failed']],
            ]
        );

        if ($dryRun) {
            $this->info(
                "Dry-run selesai. Total: {$result['total']}, Valid: {$result['valid']}, Missing: {$result['missing']}, Stale: {$result['stale']}, Akan diproses: {$result['would_sync']}."
            );

            return self::SUCCESS;
        }

        $this->info(
            "Selesai. Total: {$result['total']}, Berhasil: {$result['synced']}, Dilewati: {$result['skipped']}, Gagal: {$result['failed']}."
        );

        if (! empty($result['failed_ids'])) {
            $failedList = implode(', ', $result['failed_ids']);
            $this->warn("ID obat yang gagal diproses: {$failedList}");
            $this->line('Jalankan ulang "php artisan obat:sync-embeddings" setelah gangguan teratasi (embedding yang sudah valid otomatis dilewati).');
        }
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
