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
    public const DEFAULT_MIN_SIMILARITY = 0.635;
    private const MAX_SCORE_DROP = 0.055;
    private const MIN_TOP_Z_SCORE = 1.0;
    private const MIN_ITEM_Z_SCORE = 0.90;
    private const MIN_TOP_GAP_ABOVE_MEAN = 0.025;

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
        if (DB::getDriverName() !== 'pgsql' || trim($query) === '') {
            return [];
        }

        $vector = $this->embedText($query, 'RETRIEVAL_QUERY');
        if ($vector === null) {
            return [];
        }

        $literal = $this->formatVectorLiteral($vector);
        $limit = max(1, min(100, $limit));
        $poolLimit = max($limit, 50);

        try {
            // Ambil pool skor terurut tanpa memotong terlalu awal agar distribusi baseline
            // (mean & stddev) dapat dihitung secara akurat untuk menyaring noise/hubness.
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

            $sql .= ' ORDER BY e.embedding <=> ?::vector ASC
                      LIMIT ?';

            $bindings[] = $literal;
            $bindings[] = $poolLimit;

            $rows = DB::select($sql, $bindings);
            if (empty($rows)) {
                return [];
            }

            $rankedScores = [];
            foreach ($rows as $row) {
                $rankedScores[(int) $row->id] = max(0.0, (float) $row->similarity);
            }

            return $this->filterRelevantScores($rankedScores, $limit, $minSimilarity);
        } catch (\Throwable $e) {
            Log::info('Semantic search skipped, falling back to keyword search: ' . $e->getMessage());

            return [];
        }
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
