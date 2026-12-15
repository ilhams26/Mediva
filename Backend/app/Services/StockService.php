<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Obat;
use App\Models\PergerakanStok;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
<<<<<<< HEAD
=======
use Illuminate\Validation\ValidationException;
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

/**
 * StockService — Domain manajemen stok & batch (Staf only).
 *
 * - getBatches: daftar batch dengan filter obat & search, urut FEFO
 * - createBatch: buat batch baru dan catat pergerakan stok 'masuk'
 * - adjustBatch: sesuaikan jumlah_sisa dan catat pergerakan stok 'penyesuaian'
 * - lowStockAlerts: daftar obat aktif dengan stok non-expired <= stok_minimum
 * - getMovements: riwayat pergerakan stok beserta relasi obat & batch
 */
class StockService
{
    public function getBatches(?int $obatId, ?string $search, int $perPage = 15): LengthAwarePaginator
    {
        $query = Batch::query()->with('obat');

        if (!is_null($obatId)) {
            $query->where('obat_id', $obatId);
        }

        $keyword = trim((string) ($search ?? ''));
        if ($keyword !== '') {
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $pattern = '%' . $escaped . '%';

            $query->where(function ($q) use ($operator, $pattern) {
                $q->where('batch_number', $operator, $pattern)
                    ->orWhereHas('obat', fn ($obat) => $obat->where('nama', $operator, $pattern));
            });
        }

        return $query->orderBy('expired_date', 'asc')->paginate($perPage);
    }

    /**
     * Buat batch baru sekaligus mencatat pergerakan stok masuk.
     */
    public function createBatch(array $data, ?int $createdBy = null): Batch
    {
        return DB::transaction(function () use ($data, $createdBy): Batch {
            $batch = Batch::create([
                'obat_id' => $data['obat_id'],
                'batch_number' => $data['batch_number'],
                'expired_date' => $data['expired_date'],
                'jumlah_awal' => $data['jumlah_awal'],
                'jumlah_sisa' => $data['jumlah_awal'],
            ]);

            PergerakanStok::create([
                'obat_id' => $batch->obat_id,
                'batch_id' => $batch->id,
                'tipe' => 'masuk',
                'jumlah' => $batch->jumlah_awal,
                'sumber' => 'batch_baru',
                'referensi_id' => $batch->id,
                'keterangan' => "Penambahan batch baru {$batch->batch_number}",
                'created_by' => $createdBy,
            ]);

            return $batch->load('obat');
        });
    }

    /**
     * Sesuaikan jumlah_sisa batch dan catat pergerakan stok penyesuaian beserta alasan.
     */
    public function adjustBatch(int $id, int $jumlahSisa, ?int $createdBy = null, ?string $alasan = null): ?Batch
    {
        if ($jumlahSisa < 0) {
            throw new \InvalidArgumentException('Jumlah stok tidak boleh negatif.');
        }

        return DB::transaction(function () use ($id, $jumlahSisa, $createdBy, $alasan): ?Batch {
            $batch = Batch::where('id', $id)->lockForUpdate()->first();

            if (!$batch) {
                return null;
            }

            $oldSisa = (int) $batch->jumlah_sisa;
            $diff = $jumlahSisa - $oldSisa;

            $batch->update(['jumlah_sisa' => $jumlahSisa]);

            if ($diff !== 0) {
                $cleanAlasan = trim((string) ($alasan ?? ''));
                $baseNote = "Penyesuaian batch {$batch->batch_number}: {$oldSisa} -> {$jumlahSisa}";
                $keterangan = $cleanAlasan !== '' ? "{$baseNote} ({$cleanAlasan})" : $baseNote;

                PergerakanStok::create([
                    'obat_id' => $batch->obat_id,
                    'batch_id' => $batch->id,
                    'tipe' => 'penyesuaian',
                    'jumlah' => abs($diff),
                    'sumber' => 'penyesuaian_manual',
                    'referensi_id' => $batch->id,
                    'keterangan' => $keterangan,
                    'created_by' => $createdBy,
                ]);
            }

            return $batch->fresh('obat');
        });
    }

    public function getBatchById(int $id): ?Batch
    {
        return Batch::with('obat')->find($id);
    }

    /**
<<<<<<< HEAD
=======
     * Hapus batch secara permanen.
     * Ditolak jika batch masih direferensikan oleh stock_reservation_items.
     */
    public function deleteBatch(int $id, ?int $deletedBy = null): bool
    {
        return DB::transaction(function () use ($id, $deletedBy): bool {
            $batch = Batch::where('id', $id)->lockForUpdate()->first();

            if (!$batch) {
                return false;
            }

            if (DB::table('stock_reservation_items')->where('batch_id', $batch->id)->exists()) {
                throw ValidationException::withMessages([
                    'batch' => [
                        'Batch tidak dapat dihapus karena terkait dengan riwayat reservasi pesanan. Anda dapat menyesuaikan stoknya menjadi 0.',
                    ],
                ]);
            }

            $sisa = (int) $batch->jumlah_sisa;
            $obatId = $batch->obat_id;
            $batchNumber = $batch->batch_number;

            $batch->delete();

            if ($sisa > 0) {
                PergerakanStok::create([
                    'obat_id' => $obatId,
                    'batch_id' => null,
                    'tipe' => 'keluar',
                    'jumlah' => $sisa,
                    'sumber' => 'hapus_batch',
                    'referensi_id' => null,
                    'keterangan' => "Penghapusan batch {$batchNumber} (sisa {$sisa})",
                    'created_by' => $deletedBy,
                ]);
            }

            return true;
        });
    }

    /**
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
     * Low stock alert: obat aktif yang stok non-expired <= stok_minimum.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Obat>
     */
    public function lowStockAlerts(): \Illuminate\Support\Collection
    {
        $today = now()->toDateString();

        return Obat::where('is_active', true)
            ->select('obats.*')
            ->selectSub(
                Batch::selectRaw('COALESCE(SUM(jumlah_sisa), 0)')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.expired_date', '>=', $today),
                'stok_total_calc'
            )
            ->selectSub(
                Batch::select('batch_number')
                    ->whereColumn('batches.obat_id', 'obats.id')
                    ->where('batches.expired_date', '>=', $today)
                    ->orderByDesc('jumlah_sisa')
                    ->orderBy('expired_date', 'asc')
                    ->limit(1),
                'active_batch_number'
            )
            ->whereRaw('COALESCE((SELECT SUM(b.jumlah_sisa) FROM batches b WHERE b.obat_id = obats.id AND b.expired_date >= CURRENT_DATE), 0) <= obats.stok_minimum')
            ->with('kategori')
            ->orderBy('nama')
            ->get();
    }

    /**
     * Batch aktif (jumlah_sisa > 0) yang mendekati kedaluwarsa dalam kurang dari $days hari (default < 30 hari).
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Batch>
     */
    public function expiringSoonBatches(int $days = 30): \Illuminate\Support\Collection
    {
        $today = now()->toDateString();
        $threshold = now()->addDays($days)->toDateString();

        return Batch::query()
            ->with('obat')
            ->where('jumlah_sisa', '>', 0)
            ->where('expired_date', '>=', $today)
            ->where('expired_date', '<', $threshold)
            ->whereHas('obat', fn ($q) => $q->where('is_active', true))
            ->orderBy('expired_date', 'asc')
            ->get();
    }

    /**
     * Batch dengan sisa stok > 0 yang sudah melewati tanggal kedaluwarsa.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Batch>
     */
    public function expiredBatches(): \Illuminate\Support\Collection
    {
        $today = now()->toDateString();

        return Batch::query()
            ->with('obat')
            ->where('jumlah_sisa', '>', 0)
            ->where('expired_date', '<', $today)
            ->whereHas('obat', fn ($q) => $q->where('is_active', true))
            ->orderBy('expired_date', 'asc')
            ->get();
    }

    /**
     * Riwayat pergerakan stok beserta informasi obat & batch.
     */
    public function getMovements(
        ?int $obatId,
        ?string $tipe,
        int $perPage = 15,
        ?string $startDate = null,
        ?string $endDate = null
    ): LengthAwarePaginator {
        $query = PergerakanStok::query()->with(['obat.batches', 'batch', 'createdBy']);

        if (!is_null($obatId)) {
            $query->where('obat_id', $obatId);
        }

        if (!is_null($tipe) && $tipe !== '') {
            $query->where('tipe', $tipe);
        }

        if (!empty($startDate)) {
            $query->whereDate('created_at', '>=', $startDate);
        }

        if (!empty($endDate)) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
