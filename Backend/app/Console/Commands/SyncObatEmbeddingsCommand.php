<?php

namespace App\Console\Commands;

use App\Services\SemanticSearchService;
use Illuminate\Console\Command;

class SyncObatEmbeddingsCommand extends Command
{
    protected $signature = 'obat:sync-embeddings';

    protected $description = 'Generate dan sinkronisasi embedding pgvector untuk seluruh obat aktif.';

    public function handle(SemanticSearchService $semanticSearch): int
    {
        $this->info('Memulai sinkronisasi embedding obat aktif...');

        $result = $semanticSearch->syncAllActiveObats();

        $this->info("Selesai. Total: {$result['total']}, Berhasil: {$result['synced']}, Gagal: {$result['failed']}");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
