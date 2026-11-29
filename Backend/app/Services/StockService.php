<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Obat;
use App\Models\PergerakanStok;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('batch_number', 'like', '%' . $search . '%')
                    ->orWhereHas('obat', fn ($obat) => $obat->where('nama', 'like', '%' . $search . '%'));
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
     * Sesuaikan jumlah_sisa batch dan catat pergerakan stok penyesuaian.
     */
    public function adjustBatch(int $id, int $jumlahSisa, ?int $createdBy = null): ?Batch
    {
        if ($jumlahSisa < 0) {
            throw new \InvalidArgumentException('Jumlah stok tidak boleh negatif.');
        }

        return DB::transaction(function () use ($id, $jumlahSisa, $createdBy): ?Batch {
            $batch = Batch::where('id', $id)->lockForUpdate()->first();

            if (!$batch) {
                return null;
            }

            $oldSisa = (int) $batch->jumlah_sisa;
            $diff = $jumlahSisa - $oldSisa;

            $batch->update(['jumlah_sisa' => $jumlahSisa]);

            if ($diff !== 0) {
                PergerakanStok::create([
                    'obat_id' => $batch->obat_id,
                    'batch_id' => $batch->id,
                    'tipe' => 'penyesuaian',
                    'jumlah' => abs($diff),
                    'sumber' => 'penyesuaian_manual',
                    'referensi_id' => $batch->id,
                    'keterangan' => "Penyesuaian batch {$batch->batch_number}: {$oldSisa} -> {$jumlahSisa}",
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
     * Low stock alert: obat aktif yang stok non-expired <= stok_minimum.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Obat>
     */
    public function lowStockAlerts(): \Illuminate\Support\Collection
    {
        return Obat::where('is_active', true)
            ->whereRaw('COALESCE((SELECT SUM(b.jumlah_sisa) FROM batches b WHERE b.obat_id = obats.id AND b.expired_date >= CURRENT_DATE), 0) <= obats.stok_minimum')
            ->with('kategori')
            ->get();
    }

    /**
     * Riwayat pergerakan stok beserta informasi obat & batch.
     */
    public function getMovements(?int $obatId, ?string $tipe, int $perPage = 15): LengthAwarePaginator
    {
        $query = PergerakanStok::query()->with(['obat', 'batch']);

        if (!is_null($obatId)) {
            $query->where('obat_id', $obatId);
        }

        if (!is_null($tipe) && $tipe !== '') {
            $query->where('tipe', $tipe);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }
}
