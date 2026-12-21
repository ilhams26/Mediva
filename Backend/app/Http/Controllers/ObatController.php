<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateObatRequest;
use App\Http\Requests\UpdateObatRequest;
use App\Http\Resources\ObatResource;
use App\Models\Obat;
use App\Models\Order;
use App\Models\PergerakanStok;
use App\Models\Resep;
use App\Services\ObatService;
use App\Services\SecureImageUploadService;
use App\Services\StockService;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ObatController extends Controller
{
    use ApiResponse;

    public function __construct(
        private ObatService $obatService,
        private StockService $stockService,
        private SecureImageUploadService $imageUploadService
    ) {
    }

    /**
     * GET /api/obat/count — Total obat (admin only, ada di route group admin).
     */
    public function count(): JsonResponse
    {
        $total = Obat::count();

        return response()->json([
            'status' => 'success',
            'total' => $total,
        ], 200);
    }

    /**
     * GET /api/obat — Daftar obat untuk management (staf & admin read-only), support search, filter,
     * dan pagination. Gunakan GET /api/katalog/obats untuk katalog publik (pembeli).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) ($request->query('per_page') ?? 15);

        $obats = $this->obatService->getAllObats(
            $request->query('search') ? (string) $request->query('search') : null,
            $request->query('kategori_id') ? (int) $request->query('kategori_id') : null,
            $request->query('jenis'),
            $request->query('is_active') !== null ? filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN) : null,
            $perPage
        );

        return $this->success([
            'data' => ObatResource::collection($obats),
            'pagination' => [
                'current_page' => $obats->currentPage(),
                'last_page' => $obats->lastPage(),
                'per_page' => $obats->perPage(),
                'total' => $obats->total(),
            ],
        ], 'Daftar obat berhasil diambil.');
    }

    /**
     * GET /api/obat/{id} — Detail obat (management, staf & admin read-only).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $obat = $this->obatService->getObatById($id);

        if (!$obat) {
            return $this->notFound('Obat tidak ditemukan.');
        }

        return $this->success(new ObatResource($obat), 'Detail obat berhasil diambil.');
    }

    /**
     * GET /api/katalog/obats — Katalog publik obat (hanya is_active = true),
     * support search & filter (nama, kategori, jenis).
     */
    public function catalogIndex(Request $request): JsonResponse
    {
        $perPage = (int) ($request->query('per_page') ?? 15);

        $obats = $this->obatService->getCatalog(
            $request->query('search') ? (string) $request->query('search') : null,
            $request->query('kategori_id') ? (int) $request->query('kategori_id') : null,
            $request->query('jenis'),
            $perPage
        );

        return $this->success([
            'data' => ObatResource::collection($obats),
            'pagination' => [
                'current_page' => $obats->currentPage(),
                'last_page' => $obats->lastPage(),
                'per_page' => $obats->perPage(),
                'total' => $obats->total(),
            ],
        ], 'Katalog obat berhasil diambil.')
            ->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=60');
    }

    /**
     * GET /api/katalog/obats/{id} — Detail obat dari katalog publik.
     */
    public function catalogShow(Request $request, int $id): JsonResponse
    {
        $obat = $this->obatService->getObatById($id);

        if (!$obat || !$obat->is_active) {
            return $this->notFound('Obat tidak ditemukan.');
        }

        return $this->success(new ObatResource($obat), 'Detail obat berhasil diambil.')
            ->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=60');
    }

    /**
     * POST /api/obat — Buat obat baru (staf only).
     */
    public function store(CreateObatRequest $request): JsonResponse
    {
        $data = $request->validated();

        if ($request->hasFile('foto')) {
            $data['foto'] = $this->imageUploadService->storeUploadedImage($request->file('foto'), 'obat');
        } else {
            unset($data['foto']);
        }

        $obat = $this->obatService->createObat($data);

        return $this->created(new ObatResource($obat), 'Obat berhasil ditambahkan.');
    }

    public function update(UpdateObatRequest $request, int $id): JsonResponse
    {
        $existing = $this->obatService->getObatById($id);
        if (!$existing) {
            return $this->notFound('Obat tidak ditemukan.');
        }

        $data = $request->validated();

        if ($request->hasFile('foto')) {
            $newPath = $this->imageUploadService->storeUploadedImage($request->file('foto'), 'obat');
            $this->imageUploadService->deleteStoredImage($existing->foto);
            $data['foto'] = $newPath;
        } else {
            unset($data['foto']);
        }

        $obat = $this->obatService->updateObat($id, $data);

        return $this->success(new ObatResource($obat), 'Obat berhasil diperbarui.');
    }

    /**
     * DELETE /api/obat/{id} — Hapus data obat secara permanen (staf only).
     */
    public function destroy(int $id): JsonResponse
    {
        $result = $this->obatService->deleteObat($id);

        if (!$result) {
            return $this->notFound('Obat tidak ditemukan.');
        }

        if (!empty($result['foto'])) {
            $this->imageUploadService->deleteStoredImage($result['foto']);
        }

        return $this->success(null, 'Obat berhasil dihapus.');
    }

    /**
     * GET /api/dashboard/stats — Ringkasan metrik dashboard real-time dari database
     * (KPI Admin & Staf, grafik transaksi berdasar rentang tanggal, metode pembayaran,
     * serta 3 jenis notifikasi: obat menipis, mendekati kedaluwarsa < 30 hari, sudah kedaluwarsa).
     */
    public function dashboardStats(Request $request): JsonResponse
    {
        $today = Carbon::today();

        // Parse rentang tanggal grafik (default: 7 hari terakhir termasuk hari ini)
        try {
            $endDate = $request->query('end_date')
                ? Carbon::parse((string) $request->query('end_date'))->endOfDay()
                : $today->copy()->endOfDay();
            $startDate = $request->query('start_date')
                ? Carbon::parse((string) $request->query('start_date'))->startOfDay()
                : $today->copy()->subDays(6)->startOfDay();
        } catch (\Throwable) {
            $endDate = $today->copy()->endOfDay();
            $startDate = $today->copy()->subDays(6)->startOfDay();
        }

        if ($startDate->greaterThan($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        // Batasi rentang maksimal 90 hari agar query tetap ringan
        if ($startDate->diffInDays($endDate) > 90) {
            $startDate = $endDate->copy()->subDays(90)->startOfDay();
        }

        $totalObat = Obat::where('is_active', true)->count();
        $antreanPesanan = Order::whereIn('status', ['diproses', 'siap_diambil'])->count();
        $obatMasukHariIni = (int) PergerakanStok::where('tipe', 'masuk')
            ->whereDate('created_at', $today)
            ->sum('jumlah');
        $pesananSelesai = Order::where('status', 'selesai')->count();
        $pendapatanBulanIni = (float) Order::where('payment_status', 'paid')
            ->where('status', '!=', 'dibatalkan')
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('total_harga');
        $resepMenunggu = Resep::where('status', 'menunggu_validasi')->count();

        // 3 jenis notifikasi stok & kedaluwarsa
        $lowStockItems = $this->stockService->lowStockAlerts();
        $expiringSoonBatches = $this->stockService->expiringSoonBatches(30);
        $expiredBatches = $this->stockService->expiredBatches();

        $lowStockNotifs = $lowStockItems->map(function (Obat $obat) {
            $stok = array_key_exists('stok_total_calc', $obat->getAttributes())
                ? (int) $obat->stok_total_calc
                : (int) $obat->stok_total;

            return [
                'id' => 'low-' . $obat->id,
                'type' => 'low_stock',
                'obat_id' => $obat->id,
                'nama_obat' => $obat->nama,
                'batch_number' => $obat->active_batch_number ?? null,
                'kategori' => $obat->kategori?->nama,
                'stok_total' => $stok,
                'stok_minimum' => (int) $obat->stok_minimum,
                'status' => $stok <= 0 ? 'Habis' : 'Menipis',
            ];
        })->values();

        $expiringSoonNotifs = $expiringSoonBatches->map(function ($batch) use ($today) {
            $expDate = Carbon::parse($batch->expired_date)->startOfDay();
            $daysLeft = (int) $today->diffInDays($expDate, false);

            return [
                'id' => 'exp-soon-' . $batch->id,
                'type' => 'expiring_soon',
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'obat_id' => $batch->obat_id,
                'nama_obat' => $batch->obat?->nama ?? 'Obat #' . $batch->obat_id,
                'expired_date' => $expDate->toDateString(),
                'days_left' => max(0, $daysLeft),
                'jumlah_sisa' => (int) $batch->jumlah_sisa,
                'status' => 'Mendekati Kedaluwarsa',
            ];
        })->values();

        $expiredNotifs = $expiredBatches->map(function ($batch) use ($today) {
            $expDate = Carbon::parse($batch->expired_date)->startOfDay();
            $daysOverdue = (int) $expDate->diffInDays($today, false);

            return [
                'id' => 'exp-' . $batch->id,
                'type' => 'expired',
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'obat_id' => $batch->obat_id,
                'nama_obat' => $batch->obat?->nama ?? 'Obat #' . $batch->obat_id,
                'expired_date' => $expDate->toDateString(),
                'days_overdue' => max(1, $daysOverdue),
                'jumlah_sisa' => (int) $batch->jumlah_sisa,
                'status' => 'Kedaluwarsa',
            ];
        })->values();

        // Grafik transaksi real dari tabel orders (tidak termasuk dibatalkan)
        $ordersInRange = Order::where('status', '!=', 'dibatalkan')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get(['id', 'total_harga', 'metode_pembayaran', 'created_at']);

        $chartTransactions = [];
        if ($startDate->isSameDay($endDate)) {
            $buckets = [];
            for ($h = 0; $h < 24; $h += 2) {
                $label = str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':00';
                $buckets[$label] = ['tanggal' => $label, 'transaksi' => 0, 'pendapatan' => 0.0];
            }
            foreach ($ordersInRange as $order) {
                $slotHour = (int) floor(((int) $order->created_at->format('H')) / 2) * 2;
                $label = str_pad((string) $slotHour, 2, '0', STR_PAD_LEFT) . ':00';
                $buckets[$label]['transaksi']++;
                $buckets[$label]['pendapatan'] += (float) $order->total_harga;
            }
            $chartTransactions = array_values($buckets);
        } else {
            $byDate = [];
            foreach ($ordersInRange as $order) {
                $key = $order->created_at->toDateString();
                if (!isset($byDate[$key])) {
                    $byDate[$key] = ['transaksi' => 0, 'pendapatan' => 0.0];
                }
                $byDate[$key]['transaksi']++;
                $byDate[$key]['pendapatan'] += (float) $order->total_harga;
            }

            $cursor = $startDate->copy();
            while ($cursor->lessThanOrEqualTo($endDate)) {
                $key = $cursor->toDateString();
                $chartTransactions[] = [
                    'tanggal' => $cursor->locale('id')->translatedFormat('d M'),
                    'date' => $key,
                    'transaksi' => $byDate[$key]['transaksi'] ?? 0,
                    'pendapatan' => $byDate[$key]['pendapatan'] ?? 0.0,
                ];
                $cursor->addDay();
            }
        }

        // Distribusi metode pembayaran real (seluruh transaksi non-batal)
        $paymentRows = Order::where('status', '!=', 'dibatalkan')
            ->selectRaw('metode_pembayaran, COUNT(*) as total_count')
            ->groupBy('metode_pembayaran')
            ->pluck('total_count', 'metode_pembayaran');

        $totalOrdersForPayment = max(0, (int) $paymentRows->sum());
        $methodMeta = [
            'cash' => ['name' => 'Tunai (Cash)', 'fill' => '#1565c0'],
            'qris' => ['name' => 'QRIS', 'fill' => '#42a5f5'],
            'midtrans' => ['name' => 'Midtrans', 'fill' => '#90caf9'],
        ];

        $paymentMethods = [];
        foreach ($methodMeta as $key => $meta) {
            $count = (int) ($paymentRows[$key] ?? 0);
            $percentage = $totalOrdersForPayment > 0
                ? round(($count / $totalOrdersForPayment) * 100)
                : 0;
            $paymentMethods[] = [
                'key' => $key,
                'name' => $meta['name'],
                'count' => $count,
                'value' => $percentage,
                'fill' => $meta['fill'],
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_obat' => $totalObat,
                'antrean_pesanan' => $antreanPesanan,
                'obat_masuk' => $obatMasukHariIni,
                'obat_menipis' => $lowStockNotifs->count(),
                'pendapatan_bulan_ini' => $pendapatanBulanIni,
                'pesanan_selesai' => $pesananSelesai,
                'resep_menunggu' => $resepMenunggu,
                'obat_mendekati_kedaluwarsa' => $expiringSoonNotifs->count(),
                'obat_kedaluwarsa' => $expiredNotifs->count(),
                'chart_range' => [
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                ],
                'chart_transactions' => $chartTransactions,
                'payment_methods' => $paymentMethods,
                'total_transaksi_pembayaran' => $totalOrdersForPayment,
                'notifications' => [
                    'low_stock' => $lowStockNotifs,
                    'expiring_soon' => $expiringSoonNotifs,
                    'expired' => $expiredNotifs,
                ],
            ],
        ]);
    }
}
