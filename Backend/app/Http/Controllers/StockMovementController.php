<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Services\StockService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockMovementController extends Controller
{
    use ApiResponse;

    public function __construct(private StockService $stockService)
    {
    }

    /**
     * GET /api/stock/movements — Riwayat pergerakan stok realtime (staf only).
     */
    public function index(Request $request): JsonResponse
    {
        $startDate = $request->query('start_date') ? (string) $request->query('start_date') : null;
        $endDate = $request->query('end_date') ? (string) $request->query('end_date') : null;
        $obatId = $request->query('obat_id') ? (int) $request->query('obat_id') : null;
        $tipe = $request->query('tipe') ? (string) $request->query('tipe') : null;
        $perPage = min(200, max(1, (int) ($request->query('per_page') ?: 100)));

        $movements = $this->stockService->getMovements(
            $obatId,
            $tipe,
            $perPage,
            $startDate,
            $endDate
        );

        $today = now()->toDateString();
        $uniqueObatStock = [];

        $mappedData = $movements->map(function ($m) use ($today, &$uniqueObatStock) {
            $jumlah = (int) $m->jumlah;
            $pemasukan = 0;
            $pengeluaran = 0;

            if ($m->tipe === 'masuk') {
                $pemasukan = $jumlah;
            } elseif ($m->tipe === 'keluar') {
                $pengeluaran = $jumlah;
            } elseif ($m->tipe === 'penyesuaian') {
                if (preg_match('/:\s*(\d+)\s*->\s*(\d+)/', (string) ($m->keterangan ?? ''), $matches)) {
                    $before = (int) $matches[1];
                    $after = (int) $matches[2];
                    if ($after > $before) {
                        $pemasukan = $after - $before;
                    } elseif ($after < $before) {
                        $pengeluaran = $before - $after;
                    }
                }
            }

            $stokRealObat = $m->obat
                ? (int) $m->obat->batches
                    ->filter(fn ($b) => $b->expired_date && $b->expired_date->toDateString() >= $today)
                    ->sum('jumlah_sisa')
                : 0;

            if ($m->obat_id && !array_key_exists($m->obat_id, $uniqueObatStock)) {
                $uniqueObatStock[$m->obat_id] = $stokRealObat;
            }

            $namaObat = $m->obat?->nama ?? ('Obat #' . $m->obat_id);

            return [
                'id' => $m->id,
                'obat_id' => $m->obat_id,
                'nama_obat' => $namaObat,
                'obat_nama' => $namaObat,
                'batch_id' => $m->batch_id,
                'batch_number' => $m->batch?->batch_number ?? '-',
                'tipe' => $m->tipe,
                'jumlah' => $jumlah,
                'pemasukan' => $pemasukan,
                'pengeluaran' => $pengeluaran,
                'stok_akhir' => $stokRealObat,
                'stok_real' => $stokRealObat,
                'sumber' => $m->sumber,
                'referensi_id' => $m->referensi_id,
                'keterangan' => $m->keterangan ?? '-',
                'petugas' => $m->createdBy?->username ?? 'Staf',
                'created_by' => $m->created_by,
                'tanggal' => $m->created_at ? $m->created_at->format('d/m/Y H:i') : '-',
                'created_at' => $m->created_at?->toIso8601String(),
            ];
        });

        return $this->success([
            'data' => $mappedData,
            'pagination' => [
                'current_page' => $movements->currentPage(),
                'last_page' => $movements->lastPage(),
                'per_page' => $movements->perPage(),
                'total' => $movements->total(),
            ],
            'summary' => [
                'total_pemasukan' => (int) $mappedData->sum('pemasukan'),
                'total_pengeluaran' => (int) $mappedData->sum('pengeluaran'),
                'total_stok_akhir' => (int) array_sum($uniqueObatStock),
                'total_stok_real' => (int) array_sum($uniqueObatStock),
                'total_pergerakan' => (int) $movements->total(),
                'total_obat' => count($uniqueObatStock),
            ],
        ], 'Riwayat pergerakan stok berhasil diambil.');
    }

    /**
     * GET /api/stock/sales-report — Laporan penjualan obat realtime untuk Admin.
     * Hanya menghitung pesanan yang sudah lunas (paid) dan tidak dibatalkan.
     */
    public function salesReport(Request $request): JsonResponse
    {
        $startDate = $request->query('start_date') ? (string) $request->query('start_date') : null;
        $endDate = $request->query('end_date') ? (string) $request->query('end_date') : null;
        $perPage = min(200, max(1, (int) ($request->query('per_page') ?: 100)));

        $query = OrderItem::query()
            ->with(['order', 'obat.batches'])
            ->whereHas('order', function ($q) use ($startDate, $endDate) {
                $q->where('status', '!=', 'dibatalkan')
                    ->where('payment_status', 'paid');

                if (!empty($startDate)) {
                    $q->whereDate('created_at', '>=', $startDate);
                }
                if (!empty($endDate)) {
                    $q->whereDate('created_at', '<=', $endDate);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $items = $query->paginate($perPage);
        $today = now()->toDateString();
        $uniqueObatStock = [];

        $mappedData = $items->map(function ($item) use ($today, &$uniqueObatStock) {
            $stokReal = $item->obat
                ? (int) $item->obat->batches
                    ->filter(fn ($b) => $b->expired_date && $b->expired_date->toDateString() >= $today)
                    ->sum('jumlah_sisa')
                : 0;

            if ($item->obat_id && !array_key_exists($item->obat_id, $uniqueObatStock)) {
                $uniqueObatStock[$item->obat_id] = $stokReal;
            }

            $orderDate = $item->order?->created_at ?? $item->created_at;
            $tanggal = $orderDate ? $orderDate->format('d/m/Y H:i') : '-';
            $pemasukan = (float) ($item->subtotal ?? ($item->qty * $item->harga));

            return [
                'id' => $item->id,
                'order_id' => $item->order_id,
                'obat_id' => $item->obat_id,
                'kode_order' => $item->order?->order_code ?? ('ORD-' . $item->order_id),
                'order_source' => $item->order?->order_source ?? 'online',
                'tanggal' => $tanggal,
                'nama_obat' => $item->obat?->nama ?? ('Obat #' . $item->obat_id),
                'jumlah' => (int) $item->qty,
                'harga_satuan' => (float) $item->harga,
                'pemasukan' => $pemasukan,
                'stok_real' => $stokReal,
                'created_at' => $orderDate?->toIso8601String(),
            ];
        });

        $uniqueOrders = $mappedData->pluck('order_id')->filter()->unique()->count();

        return $this->success([
            'data' => $mappedData,
            'summary' => [
                'total_penjualan' => (float) $mappedData->sum('pemasukan'),
                'total_jumlah' => (int) $mappedData->sum('jumlah'),
                'total_transaksi' => $uniqueOrders,
                'total_stok_real' => (int) array_sum($uniqueObatStock),
            ],
            'pagination' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ], 'Laporan penjualan obat berhasil diambil.');
    }
}
