<?php

namespace App\Services;

use App\Models\InteraksiPengguna;
use App\Models\Obat;
use App\Models\OrderItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecommendationService
{
    public function __construct(private ?StockReservationService $stockReservation = null)
    {
        $this->stockReservation ??= app(StockReservationService::class);
    }

    /**
     * Hasilkan rekomendasi obat cerdas (hybrid: pgvector similarity + co-purchase + kategori + popularitas time-decay).
     * Hanya mengembalikan obat aktif (is_active = true) dengan stok tersedia (available_stock > 0).
     *
     * @return array{
     *     items: Collection<int, Obat>,
     *     strategy: string,
     *     metrics: array{
     *         total_active: int,
     *         candidate_pool_raw: int,
     *         candidate_pool_eligible: int,
     *         returned: int,
     *         used_candidate_pool: bool
     *     }
     * }
     */
    public function getRecommendations(?User $user = null, int $limit = 10, ?int $contextObatId = null): array
    {
        $limit = max(1, min(30, $limit));

        // 1. Kumpulkan sinyal personal user & seed terlebih dahulu (ringan, tanpa memuat seluruh katalog)
        $seedIds = [];
        $purchasedIds = [];
        $interactionWeights = [];

        if ($user !== null) {
            $windowCutoff = $this->popularityWindowCutoff();
            $now = now();

            $purchasedIds = $this->applyValidPurchaseFilter(
                OrderItem::query()
                    ->join('orders', 'order_items.order_id', '=', 'orders.id')
                    ->where('orders.user_id', $user->id)
            )
                ->pluck('order_items.obat_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $interactions = InteraksiPengguna::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', $windowCutoff)
                ->get(['obat_id', 'event_type', 'created_at']);

            $weightMap = $this->interactionWeightMap();

            foreach ($interactions as $interaction) {
                $oid = (int) $interaction->obat_id;
                $eventType = (string) $interaction->event_type;

                // Hindari double counting apabila event purchase sudah direpresentasikan pada tabel orders paid
                if ($eventType === 'purchase' && in_array($oid, $purchasedIds, true)) {
                    continue;
                }

                $baseWeight = (float) ($weightMap[$eventType] ?? $weightMap['view']);
                $decay = $this->calculateTimeDecayWeight($this->ageInDays($interaction->created_at, $now));
                $interactionWeights[$oid] = ($interactionWeights[$oid] ?? 0.0) + ($baseWeight * $decay);
            }

            $seedIds = array_values(array_unique(array_merge($purchasedIds, array_keys($interactionWeights))));
        }

        if ($contextObatId !== null) {
            $seedIds = array_values(array_unique(array_merge([$contextObatId], $seedIds)));
        }

        // 2. Tentukan apakah katalog cukup kecil untuk full scan atau memakai multi-source candidate pool
        $totalActive = Obat::query()->where('is_active', true)->count();
        if ($totalActive === 0) {
            return [
                'items'    => collect(),
                'strategy' => 'empty',
                'metrics'  => [
                    'total_active'            => 0,
                    'candidate_pool_raw'      => 0,
                    'candidate_pool_eligible' => 0,
                    'returned'                => 0,
                    'used_candidate_pool'     => false,
                ],
            ];
        }

        $poolThreshold = max(1, (int) config('recommendations.candidate_pool.enabled_threshold', 60));
        $usedCandidatePool = $totalActive > $poolThreshold;

        if ($usedCandidatePool) {
            [$eligible, $rawCandidateCount] = $this->buildEligibleCandidatesFromPool(
                $seedIds,
                $purchasedIds,
                $interactionWeights,
                $contextObatId,
                $limit
            );
        } else {
            [$eligible, $rawCandidateCount] = $this->buildEligibleCandidatesFullScan($contextObatId);
        }

        if ($eligible->isEmpty()) {
            return [
                'items'    => collect(),
                'strategy' => 'empty',
                'metrics'  => [
                    'total_active'            => $totalActive,
                    'candidate_pool_raw'      => $rawCandidateCount,
                    'candidate_pool_eligible' => 0,
                    'returned'                => 0,
                    'used_candidate_pool'     => $usedCandidatePool,
                ],
            ];
        }

        $candidateIds = $eligible->keys()->all();

        $vectorScores = [];
        $coPurchaseScores = [];
        $categoryScores = [];

        if (!empty($seedIds)) {
            $vectorScores = $this->getVectorSimilarityScores($seedIds, $candidateIds);
            $coPurchaseScores = $this->getCoPurchaseScores($seedIds, $candidateIds);
            $categoryScores = $this->getCategoryAffinityScores($seedIds, $purchasedIds, $eligible);
        }

        $popularityScores = $this->getPopularityScores($candidateIds);

        $weights = config('recommendations.weights', []);
        $wVector = (float) ($weights['vector'] ?? 5.0);
        $wCoPurchase = (float) ($weights['co_purchase'] ?? 3.0);
        $wCategory = (float) ($weights['category'] ?? 2.0);
        $wPopularity = (float) ($weights['popularity'] ?? 1.0);
        $wInteractionMult = (float) ($weights['interaction_boost_multiplier'] ?? 0.25);
        $wInteractionCap = (float) ($weights['interaction_boost_cap'] ?? 1.5);

        $scored = [];
        foreach ($candidateIds as $id) {
            $vector = (float) ($vectorScores[$id] ?? 0.0);
            $coPurchase = (float) ($coPurchaseScores[$id] ?? 0.0);
            $category = (float) ($categoryScores[$id] ?? 0.0);
            $popularity = (float) ($popularityScores[$id] ?? 0.0);
            $interactionBoost = isset($interactionWeights[$id]) && !in_array($id, $purchasedIds, true)
                ? min($wInteractionCap, $interactionWeights[$id] * $wInteractionMult)
                : 0.0;

            $scored[$id] = ($vector * $wVector)
                + ($coPurchase * $wCoPurchase)
                + ($category * $wCategory)
                + $interactionBoost
                + ($popularity * $wPopularity);
        }

        // Urutkan skor tertinggi, tie-break deterministik berdasarkan ID menaik
        uksort($scored, function (int $a, int $b) use ($scored): int {
            if ($scored[$b] === $scored[$a]) {
                return $a <=> $b;
            }

            return $scored[$b] <=> $scored[$a];
        });

        $selectedIds = array_slice(array_keys($scored), 0, $limit);
        $items = collect($selectedIds)->map(fn (int $id) => $eligible->get($id))->filter()->values();

        $strategy = 'popularity_fallback';
        if (!empty($vectorScores)) {
            $strategy = 'hybrid_pgvector';
        } elseif (!empty($seedIds) && (!empty($coPurchaseScores) || !empty($categoryScores))) {
            $strategy = $user !== null ? 'personalized_relational' : 'related_product';
        }

        return [
            'items'    => $items,
            'strategy' => $strategy,
            'metrics'  => [
                'total_active'            => $totalActive,
                'candidate_pool_raw'      => $rawCandidateCount,
                'candidate_pool_eligible' => $eligible->count(),
                'returned'                => $items->count(),
                'used_candidate_pool'     => $usedCandidatePool,
            ],
        ];
    }

    /**
     * Jalur katalog kecil (<= enabled_threshold): muat seluruh obat aktif dan filter stok via batch calculation.
     *
     * @return array{0: Collection<int, Obat>, 1: int}
     */
    private function buildEligibleCandidatesFullScan(?int $contextObatId): array
    {
        $activeObats = Obat::query()
            ->with('kategori')
            ->where('is_active', true)
            ->when($contextObatId !== null, fn ($q) => $q->where('id', '!=', $contextObatId))
            ->orderBy('id')
            ->get();

        $rawIds = $activeObats->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $stockMap = $this->stockReservation->availableStockForObatIds($rawIds);

        $eligible = collect();
        foreach ($activeObats as $obat) {
            $obatId = (int) $obat->id;
            $availableStock = (int) ($stockMap[$obatId] ?? 0);
            if ($availableStock <= 0) {
                continue;
            }

            $obat->setAttribute('stok_total_agg', $availableStock);
            $eligible->put($obatId, $obat);
        }

        return [$eligible, count($rawIds)];
    }

    /**
     * Jalur katalog berkembang (> enabled_threshold): bangun candidate pool dari gabungan sumber relevan
     * (semantic, co-purchase, kategori, popularitas, dan interaksi/histori pengguna) tanpa memuat seluruh tabel obat.
     *
     * @param  array<int>  $seedIds
     * @param  array<int>  $purchasedIds
     * @param  array<int, float>  $interactionWeights
     * @return array{0: Collection<int, Obat>, 1: int}
     */
    private function buildEligibleCandidatesFromPool(
        array $seedIds,
        array $purchasedIds,
        array $interactionWeights,
        ?int $contextObatId,
        int $limit
    ): array {
        $poolCfg = config('recommendations.candidate_pool', []);
        $semanticLimit = max(1, (int) ($poolCfg['semantic_limit'] ?? 40));
        $coPurchaseLimit = max(1, (int) ($poolCfg['co_purchase_limit'] ?? 40));
        $categoryLimit = max(1, (int) ($poolCfg['category_limit'] ?? 40));
        $popularityLimit = max(1, (int) ($poolCfg['popularity_limit'] ?? 40));
        $interactionLimit = max(1, (int) ($poolCfg['interaction_limit'] ?? 30));

        $pooledIds = [];

        if (!empty($seedIds)) {
            $pooledIds = array_merge(
                $pooledIds,
                $this->fetchSemanticCandidateIds($seedIds, $semanticLimit),
                $this->fetchCoPurchaseCandidateIds($seedIds, $coPurchaseLimit),
                $this->fetchCategoryCandidateIds($seedIds, $categoryLimit)
            );
        }

        $pooledIds = array_merge(
            $pooledIds,
            $this->fetchPopularityCandidateIds($popularityLimit)
        );

        if (!empty($interactionWeights)) {
            $sortedInteractionWeights = $interactionWeights;
            arsort($sortedInteractionWeights, SORT_NUMERIC);
            $pooledIds = array_merge(
                $pooledIds,
                array_slice(array_keys($sortedInteractionWeights), 0, $interactionLimit)
            );
        }

        if (!empty($purchasedIds)) {
            $pooledIds = array_merge($pooledIds, array_slice($purchasedIds, 0, $interactionLimit));
        }

        $pooledIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $pooledIds),
            static fn (int $id): bool => $id > 0 && ($contextObatId === null || $id !== $contextObatId)
        )));

        $stockMap = !empty($pooledIds)
            ? $this->stockReservation->availableStockForObatIds($pooledIds)
            : [];

        $eligibleIds = [];
        foreach ($pooledIds as $id) {
            if (($stockMap[$id] ?? 0) > 0) {
                $eligibleIds[] = $id;
            }
        }

        // Pengaman cold-start / ketika banyak kandidat awal stoknya nol:
        // isi kekurangan hingga minimal `$limit` dari obat aktif yang memiliki batch belum kedaluwarsa.
        if (count($eligibleIds) < $limit) {
            $needed = max($limit * 3, $limit - count($eligibleIds));
            $today = now()->toDateString();

            $fillIds = Obat::query()
                ->where('obats.is_active', true)
                ->when($contextObatId !== null, fn ($q) => $q->where('obats.id', '!=', $contextObatId))
                ->when(!empty($pooledIds), fn ($q) => $q->whereNotIn('obats.id', $pooledIds))
                ->whereExists(function ($sub) use ($today): void {
                    $sub->selectRaw('1')
                        ->from('batches')
                        ->whereColumn('batches.obat_id', 'obats.id')
                        ->where('batches.expired_date', '>=', $today)
                        ->where('batches.jumlah_sisa', '>', 0);
                })
                ->orderBy('obats.id')
                ->limit($needed)
                ->pluck('obats.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (!empty($fillIds)) {
                $pooledIds = array_values(array_unique(array_merge($pooledIds, $fillIds)));
                $fillStock = $this->stockReservation->availableStockForObatIds($fillIds);
                foreach ($fillIds as $fid) {
                    $stockMap[$fid] = (int) ($fillStock[$fid] ?? 0);
                    if ($stockMap[$fid] > 0) {
                        $eligibleIds[] = $fid;
                    }
                }
            }
        }

        $eligibleIds = array_values(array_unique($eligibleIds));
        if (empty($eligibleIds)) {
            return [collect(), count($pooledIds)];
        }

        $obats = Obat::query()
            ->with('kategori')
            ->where('is_active', true)
            ->whereIn('id', $eligibleIds)
            ->orderBy('id')
            ->get();

        $eligible = collect();
        foreach ($obats as $obat) {
            $obatId = (int) $obat->id;
            $availableStock = (int) ($stockMap[$obatId] ?? 0);
            if ($availableStock <= 0) {
                continue;
            }

            $obat->setAttribute('stok_total_agg', $availableStock);
            $eligible->put($obatId, $obat);
        }

        return [$eligible, count($pooledIds)];
    }

    /**
     * Ambil kandidat ID obat aktif terdekat secara semantik (pgvector pada PostgreSQL).
     *
     * @param  array<int>  $seedIds
     * @return array<int>
     */
    private function fetchSemanticCandidateIds(array $seedIds, int $limit): array
    {
        if (DB::getDriverName() !== 'pgsql' || empty($seedIds)) {
            return [];
        }

        try {
            $activeModel = trim((string) config('services.gemini.embedding_model', 'gemini-embedding-001'));
            if ($activeModel === '') {
                $activeModel = 'gemini-embedding-001';
            }

            $seedPlaceholders = implode(',', array_fill(0, count($seedIds), '?'));
            $sql = "
                SELECT target.obat_id
                FROM obat_embeddings AS target
                INNER JOIN obats AS o ON o.id = target.obat_id
                INNER JOIN obat_embeddings AS seed
                    ON seed.obat_id IN ({$seedPlaceholders})
                WHERE o.is_active = true
                    AND target.obat_id NOT IN ({$seedPlaceholders})
                    AND target.embedding IS NOT NULL
                    AND seed.embedding IS NOT NULL
                    AND target.embedding_model = ?
                    AND seed.embedding_model = ?
                GROUP BY target.obat_id
                ORDER BY MAX(1 - (target.embedding <=> seed.embedding)) DESC, target.obat_id ASC
                LIMIT ?
            ";

            $bindings = array_merge($seedIds, $seedIds, [$activeModel, $activeModel, $limit]);
            $rows = DB::select($sql, $bindings);

            return array_map(static fn ($row): int => (int) $row->obat_id, $rows);
        } catch (\Throwable $e) {
            Log::info('Semantic candidate pool skipped: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Ambil kandidat ID obat aktif teratas yang sering dibeli bersama produk seed pada transaksi paid.
     *
     * @param  array<int>  $seedIds
     * @return array<int>
     */
    private function fetchCoPurchaseCandidateIds(array $seedIds, int $limit): array
    {
        if (empty($seedIds)) {
            return [];
        }

        $query = DB::table('order_items as target')
            ->join('orders', 'target.order_id', '=', 'orders.id')
            ->join('obats', 'target.obat_id', '=', 'obats.id')
            ->where('obats.is_active', true)
            ->whereNotIn('target.obat_id', $seedIds)
            ->whereExists(function ($sub) use ($seedIds): void {
                $sub->selectRaw('1')
                    ->from('order_items as seed')
                    ->whereColumn('seed.order_id', 'target.order_id')
                    ->whereIn('seed.obat_id', $seedIds);
            });

        $this->applyValidPurchaseFilter($query, 'orders');

        return $query
            ->selectRaw('target.obat_id, COUNT(DISTINCT target.order_id) as pair_count')
            ->groupBy('target.obat_id')
            ->orderByDesc('pair_count')
            ->orderBy('target.obat_id')
            ->limit($limit)
            ->pluck('target.obat_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Ambil kandidat ID obat aktif sekategori dengan produk seed yang memiliki stok batch aktif.
     *
     * @param  array<int>  $seedIds
     * @return array<int>
     */
    private function fetchCategoryCandidateIds(array $seedIds, int $limit): array
    {
        if (empty($seedIds)) {
            return [];
        }

        $seedKategoriIds = Obat::query()
            ->whereIn('id', $seedIds)
            ->pluck('kategori_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($seedKategoriIds)) {
            return [];
        }

        $today = now()->toDateString();

        return Obat::query()
            ->where('obats.is_active', true)
            ->whereIn('obats.kategori_id', $seedKategoriIds)
            ->whereExists(function ($sub) use ($today): void {
                $sub->selectRaw('1')
                    ->from('batches')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.expired_date', '>=', $today)
                    ->where('batches.jumlah_sisa', '>', 0);
            })
            ->orderBy('obats.id')
            ->limit($limit)
            ->pluck('obats.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Ambil kandidat ID obat aktif populer dalam jendela waktu konfigurasi (penjualan paid & interaksi).
     *
     * @return array<int>
     */
    private function fetchPopularityCandidateIds(int $limit): array
    {
        $windowCutoff = $this->popularityWindowCutoff();
        $windowCutoffStr = $windowCutoff->toDateTimeString();

        $salesQuery = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('obats', 'order_items.obat_id', '=', 'obats.id')
            ->where('obats.is_active', true)
            ->whereRaw('COALESCE(orders.paid_at, orders.created_at) >= ?', [$windowCutoffStr]);

        $this->applyValidPurchaseFilter($salesQuery, 'orders');

        $topSoldIds = $salesQuery
            ->selectRaw('order_items.obat_id, SUM(order_items.qty) as total_qty')
            ->groupBy('order_items.obat_id')
            ->orderByDesc('total_qty')
            ->orderBy('order_items.obat_id')
            ->limit($limit)
            ->pluck('order_items.obat_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $topInteractedIds = DB::table('interaksi_penggunas')
            ->join('obats', 'interaksi_penggunas.obat_id', '=', 'obats.id')
            ->where('obats.is_active', true)
            ->whereIn('interaksi_penggunas.event_type', ['view', 'add_to_cart'])
            ->where('interaksi_penggunas.created_at', '>=', $windowCutoff)
            ->selectRaw('interaksi_penggunas.obat_id, COUNT(*) as total_events')
            ->groupBy('interaksi_penggunas.obat_id')
            ->orderByDesc('total_events')
            ->orderBy('interaksi_penggunas.obat_id')
            ->limit($limit)
            ->pluck('interaksi_penggunas.obat_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($topSoldIds, $topInteractedIds)));
    }

    /**
     * Hitung kemiripan semantik via pgvector (khusus PostgreSQL jika tabel obat_embeddings terisi).
     * Mengembalikan array kosong secara aman pada SQLite atau jika embedding belum tersedia.
     *
     * @param  array<int>  $seedIds
     * @param  array<int>  $candidateIds
     * @return array<int, float>
     */
    private function getVectorSimilarityScores(array $seedIds, array $candidateIds): array
    {
        if (DB::getDriverName() !== 'pgsql' || empty($seedIds) || empty($candidateIds)) {
            return [];
        }

        try {
            $activeModel = trim((string) config('services.gemini.embedding_model', 'gemini-embedding-001'));
            if ($activeModel === '') {
                $activeModel = 'gemini-embedding-001';
            }

            $seedPlaceholders = implode(',', array_fill(0, count($seedIds), '?'));
            $candPlaceholders = implode(',', array_fill(0, count($candidateIds), '?'));

            $sql = "
                SELECT
                    target.obat_id,
                    MAX(1 - (target.embedding <=> seed.embedding)) AS similarity
                FROM obat_embeddings AS target
                JOIN obat_embeddings AS seed
                    ON seed.obat_id IN ({$seedPlaceholders})
                WHERE target.obat_id IN ({$candPlaceholders})
                    AND target.embedding IS NOT NULL
                    AND seed.embedding IS NOT NULL
                    AND target.embedding_model = ?
                    AND seed.embedding_model = ?
                GROUP BY target.obat_id
            ";

            $rows = DB::select($sql, array_merge($seedIds, $candidateIds, [$activeModel, $activeModel]));
            $scores = [];

            foreach ($rows as $row) {
                $scores[(int) $row->obat_id] = max(0.0, (float) $row->similarity);
            }

            return $scores;
        } catch (\Throwable $e) {
            Log::info('pgvector similarity skipped, falling back to relational signals: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Terapkan filter standar transaksi pembelian yang valid (sudah dibayar dan tidak dibatalkan).
     * Kompatibel untuk Mobile Order (termasuk status diproses/siap_diambil yang sudah paid) dan Offline POS.
     */
    private function applyValidPurchaseFilter($query, string $ordersAlias = 'orders')
    {
        return $query
            ->where("{$ordersAlias}.payment_status", 'paid')
            ->where("{$ordersAlias}.status", '!=', 'dibatalkan');
    }

    /**
     * Hitung skor co-purchase (obat lain yang sering dibeli bersama produk seed dalam order yang sama)
     * menggunakan satu query agregasi SQL (JOIN orders + EXISTS seed) tanpa menarik daftar order_id ke PHP.
     *
     * @param  array<int>  $seedIds
     * @param  array<int>  $candidateIds
     * @return array<int, float>
     */
    private function getCoPurchaseScores(array $seedIds, array $candidateIds): array
    {
        if (empty($seedIds) || empty($candidateIds)) {
            return [];
        }

        $pairCounts = [];

        foreach (array_chunk($candidateIds, 500) as $candidateChunk) {
            $query = DB::table('order_items as target')
                ->join('orders', 'target.order_id', '=', 'orders.id')
                ->whereIn('target.obat_id', $candidateChunk)
                ->whereNotIn('target.obat_id', $seedIds)
                ->whereExists(function ($sub) use ($seedIds): void {
                    $sub->selectRaw('1')
                        ->from('order_items as seed')
                        ->whereColumn('seed.order_id', 'target.order_id')
                        ->whereIn('seed.obat_id', $seedIds);
                });

            $this->applyValidPurchaseFilter($query, 'orders');

            $rows = $query
                ->selectRaw('target.obat_id, COUNT(DISTINCT target.order_id) as pair_count')
                ->groupBy('target.obat_id')
                ->pluck('pair_count', 'obat_id');

            foreach ($rows as $obatId => $count) {
                $pairCounts[(int) $obatId] = (int) $count;
            }
        }

        if (empty($pairCounts)) {
            return [];
        }

        $max = max(1, max($pairCounts));
        $scores = [];
        foreach ($pairCounts as $obatId => $count) {
            $scores[(int) $obatId] = ((float) $count) / $max;
        }

        return $scores;
    }

    /**
     * Hitung afinitas kategori berdasarkan kategori produk yang pernah dibeli/dilihat/dilihat konteksnya.
     *
     * @param  array<int>  $seedIds
     * @param  array<int>  $purchasedIds
     * @param  Collection<int, Obat>  $eligible
     * @return array<int, float>
     */
    private function getCategoryAffinityScores(array $seedIds, array $purchasedIds, Collection $eligible): array
    {
        $seedKategoriIds = Obat::query()
            ->whereIn('id', $seedIds)
            ->pluck('kategori_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($seedKategoriIds)) {
            return [];
        }

        $scores = [];
        foreach ($eligible as $obatId => $obat) {
            if (in_array((int) $obat->kategori_id, $seedKategoriIds, true)) {
                // Beri bobot sedikit lebih tinggi pada obat sekategori yang belum pernah dibeli user
                $scores[$obatId] = in_array($obatId, $purchasedIds, true) ? 0.6 : 1.0;
            }
        }

        return $scores;
    }

    /**
     * Hitung bobot time-decay eksponensial W(d) = 2^(-d / H).
     */
    public function calculateTimeDecayWeight(float $ageInDays, ?float $halfLifeDays = null): float
    {
        $halfLife = $halfLifeDays ?? (float) config('recommendations.half_life_days', 30.0);
        if ($halfLife <= 0.0) {
            return 1.0;
        }

        return pow(2.0, -max(0.0, $ageInDays) / $halfLife);
    }

    private function popularityWindowCutoff(): Carbon
    {
        $windowDays = max(1, (int) config('recommendations.popularity_window_days', 90));

        return now()->subDays($windowDays);
    }

    /**
     * @return array{view: float, add_to_cart: float, purchase: float}
     */
    private function interactionWeightMap(): array
    {
        $configured = config('recommendations.interaction_weights', []);

        return [
            'view' => (float) ($configured['view'] ?? 1.0),
            'add_to_cart' => (float) ($configured['add_to_cart'] ?? 3.0),
            'purchase' => (float) ($configured['purchase'] ?? 5.0),
        ];
    }

    private function ageInDays(mixed $timestamp, Carbon $reference): float
    {
        if ($timestamp === null || $timestamp === '') {
            return 0.0;
        }

        $time = $timestamp instanceof Carbon ? $timestamp : Carbon::parse((string) $timestamp);

        return max(0.0, $time->diffInSeconds($reference, false) / 86400.0);
    }

    /**
     * Hitung skor popularitas global berbasis time-decay dari transaksi paid (menggunakan paid_at)
     * dan interaksi pengguna non-purchase (view & add_to_cart) dalam jendela waktu konfigurasi.
     * Event `purchase` di `interaksi_penggunas` tidak ditambahkan ulang agar tidak terjadi double counting
     * terhadap transaksi pada tabel `orders`.
     *
     * @param  array<int>  $candidateIds
     * @return array<int, float>
     */
    private function getPopularityScores(array $candidateIds): array
    {
        if (empty($candidateIds)) {
            return [];
        }

        $now = now();
        $windowCutoff = $this->popularityWindowCutoff();
        $windowCutoffStr = $windowCutoff->toDateTimeString();
        $weightMap = $this->interactionWeightMap();

        $raw = array_fill_keys($candidateIds, 0.0);

        // 1. Pembelian terverifikasi (paid & tidak dibatalkan) dalam jendela waktu berdasarkan paid_at
        $purchaseRows = $this->applyValidPurchaseFilter(
            OrderItem::query()
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->whereIn('order_items.obat_id', $candidateIds)
                ->whereRaw('COALESCE(orders.paid_at, orders.created_at) >= ?', [$windowCutoffStr])
        )
            ->selectRaw('order_items.obat_id, order_items.qty, COALESCE(orders.paid_at, orders.created_at) as effective_paid_at')
            ->get();

        foreach ($purchaseRows as $row) {
            $obatId = (int) $row->obat_id;
            $qty = max(0, (int) $row->qty);
            $decay = $this->calculateTimeDecayWeight($this->ageInDays($row->effective_paid_at, $now));
            $raw[$obatId] = ($raw[$obatId] ?? 0.0) + ($qty * $weightMap['purchase'] * $decay);
        }

        // 2. Interaksi view & add_to_cart dalam jendela waktu (hindari double counting purchase)
        $interactionRows = InteraksiPengguna::query()
            ->whereIn('obat_id', $candidateIds)
            ->whereIn('event_type', ['view', 'add_to_cart'])
            ->where('created_at', '>=', $windowCutoff)
            ->get(['obat_id', 'event_type', 'created_at']);

        foreach ($interactionRows as $interaction) {
            $obatId = (int) $interaction->obat_id;
            $eventWeight = (float) ($weightMap[$interaction->event_type] ?? $weightMap['view']);
            $decay = $this->calculateTimeDecayWeight($this->ageInDays($interaction->created_at, $now));
            $raw[$obatId] = ($raw[$obatId] ?? 0.0) + ($eventWeight * $decay);
        }

        $max = !empty($raw) ? max($raw) : 0.0;
        if ($max <= 0.0) {
            return [];
        }

        $scores = [];
        foreach ($raw as $id => $value) {
            if ($value > 0.0) {
                $scores[$id] = $value / $max;
            }
        }

        return $scores;
    }
}
