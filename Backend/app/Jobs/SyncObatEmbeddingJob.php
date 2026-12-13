<?php

namespace App\Jobs;

use App\Models\Obat;
use App\Services\SemanticSearchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncObatEmbeddingJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Jumlah maksimum percobaan job sebelum masuk ke failed_jobs.
     */
    public int $tries = 3;

    /**
     * Batas waktu eksekusi per percobaan (di atas HTTP timeout Gemini 20 detik).
     */
    public int $timeout = 30;

    public function __construct(
        public readonly int $obatId,
        public readonly bool $force = false
    ) {
        $this->afterCommit();
    }

    /**
     * Jeda bertahap (detik) antar retry ketika Gemini API mengalami gangguan sementara / rate limit.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 45];
    }

    public function handle(SemanticSearchService $semanticSearch): void
    {
        if (! $semanticSearch->supportsEmbeddingStorage()) {
            return;
        }

        // Selalu ambil state terbaru dari database agar job tidak memproses payload lama,
        // serta tidak membuat embedding untuk obat yang sudah dihapus atau dinonaktifkan.
        $obat = Obat::query()->with('kategori')->find($this->obatId);

        if ($obat === null || ! $obat->is_active) {
            return;
        }

        $result = $semanticSearch->syncObatEmbeddingDetailed($obat, $this->force);

        if ($result['status'] === 'failed') {
            if ($this->job !== null && $this->job->getConnectionName() === 'sync') {
                Log::warning('Sinkronisasi embedding pada koneksi queue sync dilewati karena API gagal.', [
                    'obat_id' => $this->obatId,
                    'reason' => $result['reason'],
                ]);

                return;
            }

            throw new RuntimeException(
                "Gagal menyinkronkan embedding untuk obat ID {$this->obatId}: {$result['reason']}"
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Job sinkronisasi embedding obat gagal setelah melewati batas retry.', [
            'obat_id' => $this->obatId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
