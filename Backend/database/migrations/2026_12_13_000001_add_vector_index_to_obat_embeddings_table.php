<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HNSW_INDEX_NAME = 'obat_embeddings_embedding_cosine_hnsw_idx';

    private const IVFFLAT_INDEX_NAME = 'obat_embeddings_embedding_cosine_ivfflat_idx';

    /**
     * Buat vector index pada `obat_embeddings.embedding` yang kompatibel dengan
     * operator cosine distance (`<=>`) pada `SemanticSearchService` dan `RecommendationService`.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('obat_embeddings')) {
            return;
        }

        $extension = DB::selectOne("SELECT extversion FROM pg_extension WHERE extname = 'vector' LIMIT 1");
        if ($extension === null) {
            throw new RuntimeException(
                'Ekstensi pgvector (vector) belum aktif pada database PostgreSQL. Aktifkan CREATE EXTENSION IF NOT EXISTS vector terlebih dahulu.'
            );
        }

        // Cegah pembuatan indeks vector duplikat pada kolom embedding apabila sudah ada indeks hnsw/ivfflat.
        $existingIndexes = DB::select(
            "SELECT indexname, indexdef
             FROM pg_indexes
             WHERE schemaname = current_schema()
               AND tablename = 'obat_embeddings'"
        );

        foreach ($existingIndexes as $index) {
            $def = strtolower((string) ($index->indexdef ?? ''));
            $isVectorIndex = str_contains($def, 'using hnsw') || str_contains($def, 'using ivfflat');
            $targetsEmbedding = str_contains($def, '(embedding');

            if ($isVectorIndex && $targetsEmbedding) {
                return;
            }
        }

        $rawVersion = (string) ($extension->extversion ?? '0.0.0');
        $cleanVersion = preg_replace('/[^0-9.].*$/', '', $rawVersion) ?: '0.0.0';

        // pgvector >= 0.5.0 mendukung HNSW yang aman dibuat pada tabel kecil maupun berkembang tanpa perlu REINDEX berkala.
        if (version_compare($cleanVersion, '0.5.0', '>=')) {
            DB::statement(sprintf(
                'CREATE INDEX IF NOT EXISTS %s ON obat_embeddings USING hnsw (embedding vector_cosine_ops) WITH (m = 16, ef_construction = 64);',
                self::HNSW_INDEX_NAME
            ));

            return;
        }

        // Fallback kompatibilitas untuk pgvector < 0.5.0 yang belum mendukung metode akses HNSW.
        Log::warning('pgvector versi < 0.5.0 terdeteksi; menggunakan indeks IVFFlat vector_cosine_ops sebagai alternatif HNSW.', [
            'pgvector_version' => $rawVersion,
        ]);

        DB::statement(sprintf(
            'CREATE INDEX IF NOT EXISTS %s ON obat_embeddings USING ivfflat (embedding vector_cosine_ops) WITH (lists = 10);',
            self::IVFFLAT_INDEX_NAME
        ));
    }

    /**
     * Hapus vector index tanpa mengganggu data embedding yang sudah tersimpan.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(sprintf('DROP INDEX IF EXISTS %s;', self::HNSW_INDEX_NAME));
        DB::statement(sprintf('DROP INDEX IF EXISTS %s;', self::IVFFLAT_INDEX_NAME));
    }
};
