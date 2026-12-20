<?php

namespace App\Services;

use App\Jobs\SyncObatEmbeddingJob;
use App\Models\Batch;
use App\Models\Obat;
use App\Models\OrderItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ObatService
{
    public function __construct(private ?SemanticSearchService $semanticSearch = null)
    {
        $this->semanticSearch ??= app(SemanticSearchService::class);
    }
    /**
     * Tambahkan subquery ringkasan stok & kedaluwarsa (< 30 hari) agar tidak terjadi N+1 query.
     */
    private function withStockSummary($query)
    {
        $today = now()->toDateString();
        $expiringThreshold = now()->addDays(30)->toDateString();

        return $query
            ->select('obats.*')
            ->selectSub(
                Batch::selectRaw('COALESCE(SUM(jumlah_sisa), 0)')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.expired_date', '>=', $today),
                'stok_total_agg'
            )
            ->selectSub(
                Batch::selectRaw('COALESCE(SUM(jumlah_sisa), 0)')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.jumlah_sisa', '>', 0)
                    ->where('batches.expired_date', '>=', $today)
                    ->where('batches.expired_date', '<', $expiringThreshold),
                'expiring_soon_stock_agg'
            )
            ->selectSub(
                Batch::selectRaw('COALESCE(SUM(jumlah_sisa), 0)')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.jumlah_sisa', '>', 0)
                    ->where('batches.expired_date', '<', $today),
                'expired_stock_agg'
            )
            ->selectSub(
                Batch::selectRaw('MIN(expired_date)')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.jumlah_sisa', '>', 0)
                    ->where('batches.expired_date', '>=', $today),
                'nearest_expired_date_agg'
            );
    }

    /**
     * Daftar obat (management): support search case-insensitive akurat pada nama & kategori,
     * filter kategori/jenis/is_active, dan pagination.
     * Mengikuti aturan bisnis: JANGAN gunakan SoftDeletes, gunakan is_active = false.
     */
    public function getAllObats(
        ?string $search,
        ?int $kategoriId,
        ?string $jenis,
        ?bool $isActive,
        int $perPage = 15
    ): LengthAwarePaginator {
        $query = $this->withStockSummary(Obat::query()->with('kategori'));

        if (!is_null($isActive)) {
            $query->where('is_active', $isActive);
        }

        if (!is_null($kategoriId)) {
            $query->where('kategori_id', $kategoriId);
        }

        if (!is_null($jenis)) {
            $query->where('jenis', $jenis);
        }

        $keyword = trim((string) ($search ?? ''));
        if ($keyword !== '') {
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $pattern = '%' . $escaped . '%';
            $prefixPattern = $escaped . '%';

            // Fokuskan pencarian pada nama obat dan nama kategori (hindari deskripsi agar hasil akurat)
            $query->where(function ($q) use ($operator, $pattern) {
                $q->where('nama', $operator, $pattern)
                    ->orWhereHas('kategori', fn ($kat) => $kat->where('nama', $operator, $pattern));
            });

            // Prioritaskan obat yang namanya diawali kata kunci pencarian
            if (DB::getDriverName() === 'pgsql') {
                $query->orderByRaw('CASE WHEN nama ILIKE ? THEN 0 WHEN nama ILIKE ? THEN 1 ELSE 2 END', [
                    $prefixPattern,
                    $pattern,
                ]);
            }
        }

        return $query->orderBy('nama')->paginate($perPage);
    }

    /**
     * Katalog publik (mobile/web pembeli): hanya obat aktif, mendukung hybrid semantic search
     * (pgvector similarity + pencarian nama, deskripsi, dan kategori).
     */
    public function getCatalog(?string $search, ?int $kategoriId, ?string $jenis, int $perPage = 15): LengthAwarePaginator
    {
        $keyword = trim((string) ($search ?? ''));
        if ($keyword === '') {
            return $this->getAllObats(null, $kategoriId, $jenis, true, $perPage);
        }

        $semanticScores = $this->semanticSearch->searchObatIds(
            $keyword,
            $kategoriId,
            $jenis,
            50,
            SemanticSearchService::DEFAULT_MIN_SIMILARITY
        );
        $semanticIds = array_keys($semanticScores);

        $query = $this->withStockSummary(Obat::query()->with('kategori'))
            ->where('is_active', true);

        if (!is_null($kategoriId)) {
            $query->where('kategori_id', $kategoriId);
        }

        if (!is_null($jenis)) {
            $query->where('jenis', $jenis);
        }

        $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
        $pattern = '%' . $escaped . '%';
        $prefixPattern = $escaped . '%';

        // Ekstrak kata kunci bermakna (buang stopword seperti "obat", "untuk", dll.) agar
        // fallback keyword tetap akurat untuk frasa keluhan seperti "obat sakit kepala".
        $stopwords = [
            'obat', 'yang', 'dan', 'untuk', 'buat', 'cari', 'mau', 'beli',
            'ada', 'apa', 'saya', 'ini', 'itu', 'dengan', 'dari', 'tidak',
            'atau', 'pada', 'ke', 'di', 'nya', 'tolong',
        ];
        $rawTokens = preg_split('/[^a-zA-Z0-9]+/u', mb_strtolower($keyword)) ?: [];
        $meaningfulTokens = array_values(array_unique(array_filter(
            $rawTokens,
            static fn (string $token): bool => mb_strlen($token) >= 2 && ! in_array($token, $stopwords, true)
        )));

        $query->where(function ($q) use ($operator, $pattern, $semanticIds, $meaningfulTokens) {
            $q->where('nama', $operator, $pattern)
                ->orWhere('deskripsi', $operator, $pattern)
                ->orWhereHas('kategori', fn ($kat) => $kat->where('nama', $operator, $pattern));

            if (! empty($meaningfulTokens)) {
                $q->orWhere(function ($tokenQuery) use ($operator, $meaningfulTokens) {
                    foreach ($meaningfulTokens as $token) {
                        $tokenEscaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token);
                        $tokenPattern = '%' . $tokenEscaped . '%';
                        $tokenQuery->where(function ($fieldQuery) use ($operator, $tokenPattern) {
                            $fieldQuery->where('nama', $operator, $tokenPattern)
                                ->orWhere('deskripsi', $operator, $tokenPattern)
                                ->orWhereHas('kategori', fn ($kat) => $kat->where('nama', $operator, $tokenPattern));
                        });
                    }
                });
            }

            if (! empty($semanticIds)) {
                $q->orWhereIn('obats.id', $semanticIds);
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            $query->orderByRaw(
                'CASE WHEN nama ILIKE ? THEN 0 WHEN nama ILIKE ? THEN 1 WHEN deskripsi ILIKE ? THEN 2 ELSE 3 END',
                [$prefixPattern, $pattern, $pattern]
            );
        }

        if (!empty($semanticIds)) {
            $caseParts = [];
            $caseBindings = [];
            foreach (array_values($semanticIds) as $rank => $id) {
                $caseParts[] = 'WHEN ? THEN ?';
                $caseBindings[] = (int) $id;
                $caseBindings[] = $rank;
            }
            $query->orderByRaw('CASE obats.id ' . implode(' ', $caseParts) . ' ELSE 9999 END', $caseBindings);
        }

        return $query->orderBy('nama')->paginate($perPage);
    }

    public function getObatById(int $id): ?Obat
    {
        return Obat::with('kategori')->find($id);
    }

    public function createObat(array $data): Obat
    {
        return DB::transaction(function () use ($data): Obat {
            $obat = Obat::create([
                'kategori_id' => $data['kategori_id'],
                'nama' => $data['nama'],
                'deskripsi' => $data['deskripsi'] ?? null,
                'harga' => $data['harga'],
                'jenis' => $data['jenis'] ?? 'biasa',
                'stok_minimum' => $data['stok_minimum'] ?? 0,
                'foto' => $data['foto'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->scheduleEmbeddingSync($obat);

            return $obat;
        });
    }

    public function updateObat(int $id, array $data): ?Obat
    {
        return DB::transaction(function () use ($id, $data): ?Obat {
            $obat = Obat::with('kategori')->find($id);

            if (!$obat) {
                return null;
            }

            $obat->fill([
                'kategori_id' => $data['kategori_id'] ?? $obat->kategori_id,
                'nama' => $data['nama'] ?? $obat->nama,
                'deskripsi' => array_key_exists('deskripsi', $data) ? $data['deskripsi'] : $obat->deskripsi,
                'harga' => $data['harga'] ?? $obat->harga,
                'jenis' => $data['jenis'] ?? $obat->jenis,
                'stok_minimum' => $data['stok_minimum'] ?? $obat->stok_minimum,
                'foto' => array_key_exists('foto', $data) ? $data['foto'] : $obat->foto,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $obat->is_active,
            ]);

            $obat->save();

            $fresh = $obat->fresh('kategori');
            if ($fresh) {
                $this->scheduleEmbeddingSync($fresh);
            }

            return $fresh;
        });
    }

    /**
     * Jadwalkan pembuatan/pembaruan embedding ke Laravel Queue setelah transaksi database commit.
     */
    private function scheduleEmbeddingSync(Obat $obat): void
    {
        if (!$obat->is_active || !$this->semanticSearch->supportsEmbeddingStorage()) {
            return;
        }

        try {
            SyncObatEmbeddingJob::dispatch((int) $obat->id)->afterCommit();
        } catch (\Throwable $e) {
            Log::warning('Penjadwalan job embedding obat gagal: ' . $e->getMessage(), [
                'obat_id' => $obat->id,
            ]);
        }
    }

    /**
     * Hapus data obat secara permanen (hard delete).
     * Ditolak dengan pesan jelas jika obat sudah tercatat di riwayat transaksi (order_items).
     *
     * @return array{deleted: bool, foto: ?string}|null
     */
    public function deleteObat(int $id): ?array
    {
        $obat = Obat::find($id);

        if (!$obat) {
            return null;
        }

        if (OrderItem::where('obat_id', $obat->id)->exists()) {
            throw ValidationException::withMessages([
                'obat' => [
                    'Obat tidak dapat dihapus permanen karena sudah tercatat dalam riwayat transaksi pesanan. Silakan nonaktifkan obat melalui menu Edit Obat.',
                ],
            ]);
        }

        $foto = $obat->foto;

        DB::transaction(function () use ($obat): void {
            $obat->delete();
        });

        return [
            'deleted' => true,
            'foto' => $foto,
        ];
    }
}
