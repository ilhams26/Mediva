<?php

namespace App\Services;

use App\Models\Obat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SemanticSearchService — Layanan embedding & pencarian semantik katalog obat berbasis pgvector.
 */
class SemanticSearchService
{
    public const VECTOR_DIMENSIONS = 768;

    public const DEFAULT_MIN_SIMILARITY = 0.635;

    public const STATUS_VALID = 'valid';

    public const STATUS_MISSING = 'missing';

    public const STATUS_STALE = 'stale';

    private const MAX_SCORE_DROP = 0.055;

    private const MIN_TOP_Z_SCORE = 1.0;

    private const MIN_ITEM_Z_SCORE = 0.90;

    private const MIN_TOP_GAP_ABOVE_MEAN = 0.025;

    /**
     * Nama model embedding Gemini yang sedang aktif pada konfigurasi.
     */
    public function activeEmbeddingModel(): string
    {
        $configured = trim((string) config('services.gemini.embedding_model', 'gemini-embedding-001'));

        return $configured !== '' ? $configured : 'gemini-embedding-001';
    }

    /**
     * Periksa apakah driver database saat ini mendukung penyimpanan record `obat_embeddings`.
     */
    public function supportsEmbeddingStorage(): bool
    {
        return in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true);
    }

    /**
     * Validasi ketat hasil vektor embedding agar selalu berupa list 768 angka finite dengan magnitudo > 0.
     *
     * @return array<int, float>|null
     */
    public function validateEmbeddingValues(mixed $values): ?array
    {
        if (! is_array($values) || count($values) !== self::VECTOR_DIMENSIONS || ! array_is_list($values)) {
            return null;
        }

        $normalized = [];
        $normSquared = 0.0;

        foreach ($values as $value) {
            if (! (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)))) {
                return null;
            }

            $floatValue = (float) $value;
            if (! is_finite($floatValue)) {
                return null;
            }

            $normalized[] = $floatValue;
            $normSquared += $floatValue * $floatValue;
        }

        if ($normSquared <= 0.0 || ! is_finite($normSquared)) {
            return null;
        }

        return $normalized;
    }

    /**
     * Hasilkan vektor embedding 768-dimensi melalui Gemini Embedding API.
     *
     * @return array<int, float>|null
     */
    public function embedText(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): ?array
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }

        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            if ($taskType === 'RETRIEVAL_DOCUMENT') {
                Log::warning('Gemini embedding dilewati karena GEMINI_API_KEY belum dikonfigurasi.');
            }

            return null;
        }

        $model = $this->activeEmbeddingModel();
        $cacheKey = null;
        if ($taskType === 'RETRIEVAL_QUERY') {
            $cacheKey = 'mediva:emb:q:'.sha1($model.'|'.mb_strtolower($clean));
            $cached = Cache::get($cacheKey);
            $validatedCached = $this->validateEmbeddingValues($cached);
            if ($validatedCached !== null) {
                return $validatedCached;
            }
        }

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = max(1, (int) config('services.gemini.timeout', 20));
        $url = "{$baseUrl}/models/{$model}:embedContent";

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($url, [
                    'content' => [
                        'parts' => [['text' => $clean]],
                    ],
                    'taskType' => $taskType,
                    'outputDimensionality' => self::VECTOR_DIMENSIONS,
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini embedding API returned non-2xx status', [
                    'status' => $response->status(),
                    'model' => $model,
                    'task_type' => $taskType,
                ]);

                return null;
            }

            $rawValues = $response->json('embedding.values');
            $normalized = $this->validateEmbeddingValues($rawValues);
            if ($normalized === null) {
                Log::warning('Gemini embedding response invalid or dimension mismatch', [
                    'expected_dimensions' => self::VECTOR_DIMENSIONS,
                    'received_count' => is_array($rawValues) ? count($rawValues) : null,
                    'model' => $model,
                ]);

                return null;
            }

            if ($cacheKey !== null) {
                Cache::put($cacheKey, $normalized, now()->addMinutes(10));
            }

            return $normalized;
        } catch (\Throwable $e) {
            Log::warning('Gemini embedding request failed: '.$e->getMessage(), [
                'model' => $model,
                'task_type' => $taskType,
            ]);

            return null;
        }
    }

    /**
     * Susun teks dokumen terstruktur & deterministik untuk satu produk obat hanya dari data aktual
     * yang tersimpan di database (nama, kategori, jenis, deskripsi) tanpa fabrikasi informasi medis.
     * Menjadi sumber tunggal bagi create, update, SyncObatEmbeddingJob, bulk sync, dan deteksi stale.
     */
    public function buildObatDocument(Obat $obat): string
    {
        $obat->loadMissing('kategori');

        $normalize = static function (?string $value): string {
            $cleaned = preg_replace('/\s+/u', ' ', trim((string) ($value ?? '')));

            return is_string($cleaned) ? $cleaned : '';
        };

        $nama = $normalize($obat->nama);
        $kategori = $normalize($obat->kategori?->nama);
        $jenis = $obat->jenis === 'keras'
            ? 'Obat keras (wajib resep dokter)'
            : 'Obat biasa (obat bebas)';
        $deskripsi = $normalize($obat->deskripsi);

        $lines = [];
        if ($nama !== '') {
            $lines[] = "Nama obat: {$nama}";
        }
        if ($kategori !== '') {
            $lines[] = "Kategori: {$kategori}";
        }
        $lines[] = "Jenis obat: {$jenis}";
        if ($deskripsi !== '') {
            $lines[] = "Deskripsi: {$deskripsi}";
        }

        return implode("\n", $lines);
    }

    /**
     * Hitung fingerprint SHA-256 deterministik dari dokumen obat untuk deteksi perubahan konten (staleness).
     */
    public function documentFingerprint(string $content): string
    {
        return hash('sha256', trim($content));
    }

    /**
     * Ambil metadata embedding ringan untuk sekumpulan ID obat tanpa memindahkan payload vektor penuh pada PostgreSQL.
     *
     * @param  array<int, int>  $obatIds
     * @return array<int, object>
     */
    public function fetchEmbeddingMetadataMap(array $obatIds): array
    {
        if (! $this->supportsEmbeddingStorage()) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $obatIds),
            static fn (int $id): bool => $id > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            $rows = DB::select(
                "SELECT obat_id,
                        content,
                        embedding_model,
                        CASE WHEN embedding IS NOT NULL THEN 1 ELSE 0 END AS has_embedding,
                        CASE WHEN embedding IS NOT NULL THEN vector_dims(embedding) ELSE NULL END AS embedding_dims
                 FROM obat_embeddings
                 WHERE obat_id IN ({$placeholders})",
                $ids
            );

            $map = [];
            foreach ($rows as $row) {
                $map[(int) $row->obat_id] = $row;
            }

            return $map;
        }

        $rows = DB::select(
            "SELECT obat_id,
                    content,
                    embedding_model,
                    CASE WHEN embedding IS NOT NULL AND TRIM(embedding) != '' THEN 1 ELSE 0 END AS has_embedding,
                    embedding AS raw_embedding
             FROM obat_embeddings
             WHERE obat_id IN ({$placeholders})",
            $ids
        );

        $map = [];
        foreach ($rows as $row) {
            $dims = null;
            if ((int) $row->has_embedding === 1) {
                $decoded = json_decode((string) $row->raw_embedding, true);
                if (! is_array($decoded)) {
                    $dims = 0;
                } elseif (count($decoded) !== self::VECTOR_DIMENSIONS) {
                    $dims = count($decoded);
                } else {
                    $dims = $this->validateEmbeddingValues($decoded) !== null ? self::VECTOR_DIMENSIONS : 0;
                }
            }

            unset($row->raw_embedding);
            $row->embedding_dims = $dims;
            $map[(int) $row->obat_id] = $row;
        }

        return $map;
    }

    /**
     * Evaluasi apakah embedding suatu obat berstatus `valid`, `missing`, atau `stale`.
     *
     * @return array{
     *     status: string,
     *     reason: ?string,
     *     expected_content: string,
     *     expected_hash: string,
     *     expected_model: string
     * }
     */
    public function evaluateEmbeddingState(
        Obat $obat,
        ?object $embeddingMeta = null,
        bool $metaWasPreloaded = false
    ): array {
        $expectedContent = $this->buildObatDocument($obat);
        $expectedHash = $this->documentFingerprint($expectedContent);
        $expectedModel = $this->activeEmbeddingModel();

        if (! $metaWasPreloaded && $embeddingMeta === null && $obat->id !== null) {
            $map = $this->fetchEmbeddingMetadataMap([(int) $obat->id]);
            $embeddingMeta = $map[(int) $obat->id] ?? null;
        }

        if ($embeddingMeta === null) {
            return [
                'status' => self::STATUS_MISSING,
                'reason' => 'no_record',
                'expected_content' => $expectedContent,
                'expected_hash' => $expectedHash,
                'expected_model' => $expectedModel,
            ];
        }

        if ((int) ($embeddingMeta->has_embedding ?? 0) !== 1) {
            return [
                'status' => self::STATUS_MISSING,
                'reason' => 'null_vector',
                'expected_content' => $expectedContent,
                'expected_hash' => $expectedHash,
                'expected_model' => $expectedModel,
            ];
        }

        $dims = $embeddingMeta->embedding_dims ?? null;
        if ($dims !== null && (int) $dims !== self::VECTOR_DIMENSIONS) {
            return [
                'status' => self::STATUS_STALE,
                'reason' => 'invalid_dimensions',
                'expected_content' => $expectedContent,
                'expected_hash' => $expectedHash,
                'expected_model' => $expectedModel,
            ];
        }

        if (trim((string) ($embeddingMeta->embedding_model ?? '')) !== $expectedModel) {
            return [
                'status' => self::STATUS_STALE,
                'reason' => 'model_mismatch',
                'expected_content' => $expectedContent,
                'expected_hash' => $expectedHash,
                'expected_model' => $expectedModel,
            ];
        }

        $storedHash = $this->documentFingerprint((string) ($embeddingMeta->content ?? ''));
        if (! hash_equals($expectedHash, $storedHash)) {
            return [
                'status' => self::STATUS_STALE,
                'reason' => 'content_changed',
                'expected_content' => $expectedContent,
                'expected_hash' => $expectedHash,
                'expected_model' => $expectedModel,
            ];
        }

        return [
            'status' => self::STATUS_VALID,
            'reason' => null,
            'expected_content' => $expectedContent,
            'expected_hash' => $expectedHash,
            'expected_model' => $expectedModel,
        ];
    }

    /**
     * Kembalikan status ringkas embedding obat (`valid`, `missing`, atau `stale`).
     */
    public function getEmbeddingStatus(Obat $obat): string
    {
        return $this->evaluateEmbeddingState($obat)['status'];
    }

    /**
     * Format array float menjadi literal vector PostgreSQL `[x1,x2,...]`.
     *
     * @param  array<int, float>  $values
     */
    public function formatVectorLiteral(array $values): string
    {
        $parts = array_map(static fn (float $v): string => sprintf('%.8F', $v), $values);

        return '['.implode(',', $parts).']';
    }

    /**
     * Simpan atau perbarui baris `obat_embeddings` secara atomik (kompatibel PostgreSQL pgvector & SQLite test).
     *
     * @param  array<int, float>  $vector
     */
    private function upsertEmbeddingRecord(int $obatId, string $content, string $model, array $vector): void
    {
        $literal = $this->formatVectorLiteral($vector);
        $now = now()->toDateTimeString();

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'INSERT INTO obat_embeddings (obat_id, content, embedding_model, embedding, created_at, updated_at)
                 VALUES (?, ?, ?, ?::vector, ?, ?)
                 ON CONFLICT (obat_id) DO UPDATE SET
                     content = EXCLUDED.content,
                     embedding_model = EXCLUDED.embedding_model,
                     embedding = EXCLUDED.embedding,
                     updated_at = EXCLUDED.updated_at',
                [$obatId, $content, $model, $literal, $now, $now]
            );

            return;
        }

        DB::table('obat_embeddings')->upsert(
            [[
                'obat_id' => $obatId,
                'content' => $content,
                'embedding_model' => $model,
                'embedding' => $literal,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['obat_id'],
            ['content', 'embedding_model', 'embedding', 'updated_at']
        );
    }

    /**
     * Sinkronisasi embedding satu obat dengan informasi detail hasil (`synced`, `skipped`, atau `failed`).
     *
     * @return array{status: string, state: string, reason: ?string}
     */
    public function syncObatEmbeddingDetailed(
        Obat $obat,
        bool $force = false,
        ?object $preloadedMeta = null,
        bool $metaWasPreloaded = false
    ): array {
        if (! $this->supportsEmbeddingStorage()) {
            return [
                'status' => 'failed',
                'state' => 'unsupported_driver',
                'reason' => 'Database driver tidak mendukung penyimpanan embedding.',
            ];
        }

        if (! $obat->is_active) {
            return [
                'status' => 'skipped',
                'state' => 'inactive',
                'reason' => 'Obat berstatus nonaktif.',
            ];
        }

        $evaluation = $this->evaluateEmbeddingState($obat, $preloadedMeta, $metaWasPreloaded);

        if (! $force && $evaluation['status'] === self::STATUS_VALID) {
            return [
                'status' => 'skipped',
                'state' => self::STATUS_VALID,
                'reason' => null,
            ];
        }

        $vector = $this->embedText($evaluation['expected_content'], 'RETRIEVAL_DOCUMENT');
        if ($vector === null) {
            return [
                'status' => 'failed',
                'state' => $evaluation['status'],
                'reason' => 'Gagal memperoleh vektor embedding 768 dimensi yang valid dari Gemini API.',
            ];
        }

        $this->upsertEmbeddingRecord(
            (int) $obat->id,
            $evaluation['expected_content'],
            $evaluation['expected_model'],
            $vector
        );

        return [
            'status' => 'synced',
            'state' => $evaluation['status'],
            'reason' => $evaluation['reason'],
        ];
    }

    /**
     * Sinkronisasi embedding untuk satu obat ke tabel `obat_embeddings`.
     * Melewati pemanggilan API apabila embedding saat ini sudah valid (kecuali `$force = true`).
     */
    public function syncObatEmbedding(Obat $obat, bool $force = false): bool
    {
        $result = $this->syncObatEmbeddingDetailed($obat, $force);

        return in_array($result['status'], ['synced', 'skipped'], true)
            && $result['state'] !== 'inactive';
    }

    /**
     * Sinkronisasi bertahap (`chunkById`) untuk seluruh obat aktif tanpa memuat seluruh tabel ke memori.
     *
     * @param  array{
     *     chunk_size?: int,
     *     only_missing?: bool,
     *     dry_run?: bool,
     *     force?: bool,
     *     delay_ms?: int
     * }  $options
     * @return array{
     *     total: int,
     *     valid: int,
     *     missing: int,
     *     stale: int,
     *     synced: int,
     *     would_sync: int,
     *     skipped: int,
     *     failed: int,
     *     failed_ids: array<int, int>,
     *     chunks_processed: int,
     *     chunk_size: int,
     *     dry_run: bool
     * }
     */
    public function syncAllActiveObats(array $options = [], ?callable $onProgress = null): array
    {
        $chunkSize = max(1, min(1000, (int) ($options['chunk_size'] ?? config('services.gemini.sync_chunk_size', 100))));
        $onlyMissing = (bool) ($options['only_missing'] ?? false);
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $force = (bool) ($options['force'] ?? false);
        $delayMs = max(0, (int) ($options['delay_ms'] ?? config('services.gemini.sync_delay_ms', 100)));

        $stats = [
            'total' => 0,
            'valid' => 0,
            'missing' => 0,
            'stale' => 0,
            'synced' => 0,
            'would_sync' => 0,
            'skipped' => 0,
            'failed' => 0,
            'failed_ids' => [],
            'chunks_processed' => 0,
            'chunk_size' => $chunkSize,
            'dry_run' => $dryRun,
        ];

        if (! $this->supportsEmbeddingStorage()) {
            return $stats;
        }

        $apiCallsMade = 0;

        Obat::query()
            ->with('kategori')
            ->where('is_active', true)
            ->chunkById($chunkSize, function ($obats) use (
                $onlyMissing,
                $dryRun,
                $force,
                $delayMs,
                $onProgress,
                &$stats,
                &$apiCallsMade
            ): void {
                $stats['chunks_processed']++;
                $obatIds = $obats->pluck('id')->map(static fn ($id): int => (int) $id)->all();
                $metaMap = $this->fetchEmbeddingMetadataMap($obatIds);

                foreach ($obats as $obat) {
                    $stats['total']++;
                    $obatId = (int) $obat->id;
                    $meta = $metaMap[$obatId] ?? null;

                    $evaluation = $this->evaluateEmbeddingState($obat, $meta, true);
                    $state = $evaluation['status'];
                    $stats[$state]++;

                    $shouldProcess = $force
                        || $state === self::STATUS_MISSING
                        || (! $onlyMissing && $state === self::STATUS_STALE);

                    if (! $shouldProcess) {
                        $stats['skipped']++;

                        continue;
                    }

                    $stats['would_sync']++;

                    if ($dryRun) {
                        continue;
                    }

                    if ($delayMs > 0 && $apiCallsMade > 0) {
                        usleep($delayMs * 1000);
                    }

                    try {
                        $apiCallsMade++;
                        $result = $this->syncObatEmbeddingDetailed($obat, $force, $meta, true);

                        if ($result['status'] === 'synced') {
                            $stats['synced']++;
                        } elseif ($result['status'] === 'skipped') {
                            $stats['skipped']++;
                        } else {
                            $stats['failed']++;
                            $stats['failed_ids'][] = $obatId;
                            Log::warning('Bulk sync embedding obat gagal.', [
                                'obat_id' => $obatId,
                                'reason' => $result['reason'],
                            ]);
                        }
                    } catch (\Throwable $e) {
                        $stats['failed']++;
                        $stats['failed_ids'][] = $obatId;
                        Log::warning('Exception saat bulk sync embedding obat: '.$e->getMessage(), [
                            'obat_id' => $obatId,
                        ]);
                    }
                }

                if ($onProgress !== null) {
                    $onProgress($stats);
                }
            }, 'id');

        return $stats;
    }

    /**
     * Susun query SQL PostgreSQL pgvector menggunakan operator cosine distance (`<=>`) yang kompatibel
     * dengan indeks HNSW `vector_cosine_ops` dan menyaring model embedding aktif.
     *
     * @return array{sql: string, bindings: array<int, mixed>}
     */
    public function buildPgVectorSearchQuery(
        string $vectorLiteral,
        string $embeddingModel,
        ?int $kategoriId = null,
        ?string $jenis = null,
        int $poolLimit = 50
    ): array {
        $sql = 'SELECT o.id, (1 - (e.embedding <=> ?::vector)) AS similarity
                FROM obat_embeddings e
                INNER JOIN obats o ON o.id = e.obat_id
                WHERE o.is_active = true
                  AND e.embedding IS NOT NULL
                  AND e.embedding_model = ?';

        $bindings = [$vectorLiteral, $embeddingModel];

        if ($kategoriId !== null) {
            $sql .= ' AND o.kategori_id = ?';
            $bindings[] = $kategoriId;
        }

        if ($jenis !== null && $jenis !== '') {
            $sql .= ' AND o.jenis = ?';
            $bindings[] = $jenis;
        }

        $sql .= ' ORDER BY e.embedding <=> ?::vector ASC
                  LIMIT ?';

        $bindings[] = $vectorLiteral;
        $bindings[] = $poolLimit;

        return [
            'sql' => $sql,
            'bindings' => $bindings,
        ];
    }

    /**
     * Cari ID obat aktif yang paling mirip secara semantik melalui pgvector cosine similarity.
     * Mengembalikan map `[obat_id => similarity_score]` terurut dari skor tertinggi,
     * sudah disaring agar obat yang tidak relevan (noise/dummy) tidak ikut muncul.
     *
     * @return array<int, float>
     */
    public function searchObatIds(
        string $query,
        ?int $kategoriId = null,
        ?string $jenis = null,
        int $limit = 30,
        float $minSimilarity = self::DEFAULT_MIN_SIMILARITY
    ): array {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true) || trim($query) === '') {
            return [];
        }

        $activeModel = $this->activeEmbeddingModel();

        // Pada SQLite (isolated test environment), lewati pemanggilan HTTP embedding apabila tabel kosong
        // sehingga test lain yang tidak menyiapkan embedding tetap berjalan cepat tanpa HTTP call tambahan.
        if ($driver === 'sqlite') {
            $hasCompatibleRows = DB::table('obat_embeddings')
                ->where('embedding_model', $activeModel)
                ->whereNotNull('embedding')
                ->exists();

            if (! $hasCompatibleRows) {
                return [];
            }
        }

        $vector = $this->embedText($query, 'RETRIEVAL_QUERY');
        if ($vector === null) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $poolLimit = max($limit, 50);

        if ($driver === 'sqlite') {
            return $this->searchObatIdsOnSqlite($vector, $activeModel, $kategoriId, $jenis, $limit, $poolLimit, $minSimilarity);
        }

        $literal = $this->formatVectorLiteral($vector);

        try {
            $built = $this->buildPgVectorSearchQuery($literal, $activeModel, $kategoriId, $jenis, $poolLimit);
            $rows = DB::select($built['sql'], $built['bindings']);
            if (empty($rows)) {
                return [];
            }

            $rankedScores = [];
            foreach ($rows as $row) {
                $rankedScores[(int) $row->id] = max(0.0, (float) $row->similarity);
            }

            return $this->filterRelevantScores($rankedScores, $limit, $minSimilarity);
        } catch (\Throwable $e) {
            Log::info('Semantic search skipped, falling back to keyword search: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Fallback perhitungan cosine similarity identik pada SQLite in-memory khusus untuk pengujian terisolasi.
     *
     * @param  array<int, float>  $queryVector
     * @return array<int, float>
     */
    private function searchObatIdsOnSqlite(
        array $queryVector,
        string $embeddingModel,
        ?int $kategoriId,
        ?string $jenis,
        int $limit,
        int $poolLimit,
        float $minSimilarity
    ): array {
        $builder = DB::table('obat_embeddings as e')
            ->join('obats as o', 'o.id', '=', 'e.obat_id')
            ->where('o.is_active', true)
            ->whereNotNull('e.embedding')
            ->where('e.embedding_model', $embeddingModel)
            ->select(['o.id', 'e.embedding']);

        if ($kategoriId !== null) {
            $builder->where('o.kategori_id', $kategoriId);
        }

        if ($jenis !== null && $jenis !== '') {
            $builder->where('o.jenis', $jenis);
        }

        $rows = $builder->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $queryNormSq = 0.0;
        foreach ($queryVector as $qv) {
            $queryNormSq += $qv * $qv;
        }
        $queryNorm = sqrt($queryNormSq);
        if ($queryNorm <= 0.0) {
            return [];
        }

        $distances = [];
        foreach ($rows as $row) {
            $decoded = json_decode((string) $row->embedding, true);
            $candidate = $this->validateEmbeddingValues($decoded);
            if ($candidate === null) {
                continue;
            }

            $dot = 0.0;
            $candNormSq = 0.0;
            for ($i = 0; $i < self::VECTOR_DIMENSIONS; $i++) {
                $dot += $queryVector[$i] * $candidate[$i];
                $candNormSq += $candidate[$i] * $candidate[$i];
            }

            $candNorm = sqrt($candNormSq);
            if ($candNorm <= 0.0) {
                continue;
            }

            $cosineSimilarity = $dot / ($queryNorm * $candNorm);
            $cosineDistance = 1.0 - $cosineSimilarity;
            $distances[(int) $row->id] = [
                'distance' => $cosineDistance,
                'similarity' => max(0.0, 1.0 - $cosineDistance),
            ];
        }

        if (empty($distances)) {
            return [];
        }

        uasort($distances, static fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);

        $rankedScores = [];
        foreach (array_slice($distances, 0, $poolLimit, true) as $obatId => $entry) {
            $rankedScores[(int) $obatId] = $entry['similarity'];
        }

        return $this->filterRelevantScores($rankedScores, $limit, $minSimilarity);
    }

    /**
     * Saring kandidat semantic search dengan 3 lapis ambang relevansi:
     * 1. Ambang absolut minimum (`$minSimilarity`).
     * 2. Margin relatif ketat dari skor tertinggi (`topScore - MAX_SCORE_DROP`).
     * 3. Ambang statistik Z-score terhadap distribusi skor kandidat agar obat tidak relevan
     *    (termasuk data dummy dengan deskripsi generik/pendek) tersaring otomatis.
     *
     * @param  array<int, float>  $rankedScores  Map `[obat_id => similarity]` terurut menurun.
     * @return array<int, float>
     */
    public function filterRelevantScores(
        array $rankedScores,
        int $limit = 30,
        float $minSimilarity = self::DEFAULT_MIN_SIMILARITY
    ): array {
        if (empty($rankedScores)) {
            return [];
        }

        arsort($rankedScores, SORT_NUMERIC);
        $values = array_values($rankedScores);
        $topScore = $values[0];

        if ($topScore < $minSimilarity) {
            return [];
        }

        $statCutoff = $minSimilarity;
        $count = count($values);
        if ($count >= 4) {
            $mean = array_sum($values) / $count;
            $varianceSum = 0.0;
            foreach ($values as $v) {
                $diff = $v - $mean;
                $varianceSum += $diff * $diff;
            }
            $stdDev = sqrt($varianceSum / $count);

            if (($topScore - $mean) < self::MIN_TOP_GAP_ABOVE_MEAN) {
                return [];
            }

            if ($stdDev > 0.0001) {
                // Jika skor teratas pun tidak menonjol dibanding rata-rata katalog,
                // anggap query tidak punya kecocokan semantik yang kuat.
                if ($topScore < $mean + (self::MIN_TOP_Z_SCORE * $stdDev)) {
                    return [];
                }
                $statCutoff = $mean + (self::MIN_ITEM_Z_SCORE * $stdDev);
            }
        }

        $relativeCutoff = $topScore - self::MAX_SCORE_DROP;
        $effectiveCutoff = max($minSimilarity, $relativeCutoff, $statCutoff);

        $filtered = [];
        foreach ($rankedScores as $obatId => $score) {
            if ($score >= $effectiveCutoff) {
                $filtered[(int) $obatId] = $score;
                if (count($filtered) >= $limit) {
                    break;
                }
            }
        }

        return $filtered;
    }
}

<?php

namespace App\Services;

use App\Models\Obat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SemanticSearchService — Layanan embedding & pencarian semantik katalog obat berbasis pgvector.
 */
class SemanticSearchService
{
    private const VECTOR_DIMENSIONS = 768;

    /**
     * Hasilkan vektor embedding 768-dimensi melalui Gemini Embedding API.
     *
     * @return array<int, float>|null
     */
    public function embedText(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): ?array
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }

        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $cacheKey = null;
        if ($taskType === 'RETRIEVAL_QUERY') {
            $cacheKey = 'mediva:emb:q:' . sha1(mb_strtolower($clean));
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && count($cached) === self::VECTOR_DIMENSIONS) {
                return $cached;
            }
        }

        $model = (string) config('services.gemini.embedding_model', 'gemini-embedding-001');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = (int) config('services.gemini.timeout', 20);
        $url = "{$baseUrl}/models/{$model}:embedContent";

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($url, [
                    'content' => [
                        'parts' => [['text' => $clean]],
                    ],
                    'taskType' => $taskType,
                    'outputDimensionality' => self::VECTOR_DIMENSIONS,
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini embedding API returned non-2xx status', [
                    'status' => $response->status(),
                    'model' => $model,
                ]);

                return null;
            }

            $values = $response->json('embedding.values');
            if (! is_array($values) || count($values) !== self::VECTOR_DIMENSIONS) {
                Log::warning('Gemini embedding response dimension mismatch', [
                    'count' => is_array($values) ? count($values) : 0,
                ]);

                return null;
            }

            $normalized = array_map(static fn ($v): float => (float) $v, $values);

            if ($cacheKey !== null) {
                Cache::put($cacheKey, $normalized, now()->addMinutes(10));
            }

            return $normalized;
        } catch (\Throwable $e) {
            Log::warning('Gemini embedding request failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Susun teks dokumen kaya konteks untuk satu produk obat.
     */
    public function buildObatDocument(Obat $obat): string
    {
        $obat->loadMissing('kategori');
        $kategori = $obat->kategori?->nama ?? 'Umum';
        $jenis = $obat->jenis === 'keras' ? 'keras (wajib resep dokter)' : 'biasa (obat bebas)';
        $deskripsi = trim((string) ($obat->deskripsi ?? ''));

        return trim(implode("\n", array_filter([
            "Nama obat: {$obat->nama}",
            "Kategori: {$kategori}",
            "Jenis: {$jenis}",
            $deskripsi !== '' ? "Kegunaan dan deskripsi: {$deskripsi}" : null,
        ])));
    }

    /**
     * Format array float menjadi literal vector PostgreSQL `[x1,x2,...]`.
     *
     * @param  array<int, float>  $values
     */
    public function formatVectorLiteral(array $values): string
    {
        $parts = array_map(static fn (float $v): string => sprintf('%.8F', $v), $values);

        return '[' . implode(',', $parts) . ']';
    }

    /**
     * Sinkronisasi embedding untuk satu obat ke tabel `obat_embeddings`.
     */
    public function syncObatEmbedding(Obat $obat): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        $content = $this->buildObatDocument($obat);
        $vector = $this->embedText($content, 'RETRIEVAL_DOCUMENT');

        if ($vector === null) {
            return false;
        }

        $literal = $this->formatVectorLiteral($vector);
        $model = (string) config('services.gemini.embedding_model', 'gemini-embedding-001');
        $now = now()->toDateTimeString();

        DB::statement(
            'INSERT INTO obat_embeddings (obat_id, content, embedding_model, embedding, created_at, updated_at)
             VALUES (?, ?, ?, ?::vector, ?, ?)
             ON CONFLICT (obat_id) DO UPDATE SET
                 content = EXCLUDED.content,
                 embedding_model = EXCLUDED.embedding_model,
                 embedding = EXCLUDED.embedding,
                 updated_at = EXCLUDED.updated_at',
            [$obat->id, $content, $model, $literal, $now, $now]
        );

        return true;
    }

    /**
     * Sinkronisasi embedding seluruh obat aktif ke `obat_embeddings`.
     *
     * @return array{total: int, synced: int, failed: int}
     */
    public function syncAllActiveObats(): array
    {
        $obats = Obat::query()
            ->with('kategori')
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $synced = 0;
        $failed = 0;

        foreach ($obats as $obat) {
            if ($this->syncObatEmbedding($obat)) {
                $synced++;
            } else {
                $failed++;
            }
        }

        return [
            'total' => $obats->count(),
            'synced' => $synced,
            'failed' => $failed,
        ];
    }

    /**
     * Cari ID obat aktif yang paling mirip secara semantik melalui pgvector cosine similarity.
     * Mengembalikan map `[obat_id => similarity_score]` terurut dari skor tertinggi.
     *
     * @return array<int, float>
     */
    public function searchObatIds(
        string $query,
        ?int $kategoriId = null,
        ?string $jenis = null,
        int $limit = 30,
        float $minSimilarity = 0.64
    ): array {
        if (DB::getDriverName() !== 'pgsql' || trim($query) === '') {
            return [];
        }

        $vector = $this->embedText($query, 'RETRIEVAL_QUERY');
        if ($vector === null) {
            return [];
        }

        $literal = $this->formatVectorLiteral($vector);
        $limit = max(1, min(100, $limit));

        try {
            $sql = 'SELECT o.id, (1 - (e.embedding <=> ?::vector)) AS similarity
                    FROM obat_embeddings e
                    INNER JOIN obats o ON o.id = e.obat_id
                    WHERE o.is_active = true
                      AND e.embedding IS NOT NULL';

            $bindings = [$literal];

            if ($kategoriId !== null) {
                $sql .= ' AND o.kategori_id = ?';
                $bindings[] = $kategoriId;
            }

            if ($jenis !== null && $jenis !== '') {
                $sql .= ' AND o.jenis = ?';
                $bindings[] = $jenis;
            }

            $sql .= ' AND (1 - (e.embedding <=> ?::vector)) >= ?
                      ORDER BY e.embedding <=> ?::vector ASC
                      LIMIT ?';

            $bindings[] = $literal;
            $bindings[] = $minSimilarity;
            $bindings[] = $literal;
            $bindings[] = $limit;

            $rows = DB::select($sql, $bindings);
            if (empty($rows)) {
                return [];
            }

            $topScore = max(0.0, (float) $rows[0]->similarity);
            $relativeCutoff = max($minSimilarity, $topScore - 0.075);

            $scores = [];
            foreach ($rows as $row) {
                $score = max(0.0, (float) $row->similarity);
                if ($score >= $relativeCutoff) {
                    $scores[(int) $row->id] = $score;
                }
            }

            return $scores;
        } catch (\Throwable $e) {
            Log::info('Semantic search skipped, falling back to keyword search: ' . $e->getMessage());

            return [];
        }
    }
}
