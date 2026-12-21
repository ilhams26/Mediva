<?php

namespace App\Services;

use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Resep;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * OrderService — Business logic untuk order management (Mobile Order & Offline POS).
 *
 * Pemisahan alur fundamental:
 * 1. Mobile Order (order_source = 'mobile'):
 *    - user_id wajib (pembeli), created_by NULL
 *    - metode_pembayaran: 'midtrans' | 'cash'
 *    - Obat keras wajib memiliki resep berstatus 'disetujui' milik pembeli
 *    - Checkout mereservasi stok via FEFO (15 menit Midtrans, 48 jam tunai); fisik dipotong saat confirmPayment
 *    - Status awal: 'diproses', payment_status: 'unpaid'
 *
 * 2. Offline POS (order_source = 'pos'):
 *    - user_id NULL, created_by wajib (staf)
 *    - metode_pembayaran: 'cash' | 'qris' (QRIS statis manual, tanpa Midtrans)
 *    - TIDAK mewajibkan upload resep (staf memeriksa resep fisik langsung di apotek)
 *    - TIDAK memakai reservasi mobile 15m/48j — stok fisik dikurangi langsung via FEFO dalam DB transaction
 *    - Status awal: 'selesai', payment_status: 'paid', paid_at & completed_at terisi
 */
class OrderService
{
    public function __construct(
        private StockReservationService $stockReservation,
        private ?NotifikasiService $notifikasiService = null
    ) {
        $this->notifikasiService ??= app(NotifikasiService::class);
    }

    /**
     * Buat order baru (Mobile Order atau Offline POS).
     *
     * @param array $data ['user_id'=>?int, 'created_by'=>?int, 'order_source'=>'mobile'|'pos',
     *                     'items'=>array, 'metode_pembayaran'=>string, 'resep_id'=>?int,
     *                     'uang_diterima'=>?float, 'payment_confirmed'=>?bool]
     * @return Order
     * @throws ValidationException
     */
    public function createOrder(array $data): Order
    {
        $orderSource = $data['order_source'] ?? 'mobile';
        if (!in_array($orderSource, ['mobile', 'pos'], true)) {
            throw ValidationException::withMessages([
                'order_source' => ['Order source tidak valid (mobile|pos).'],
            ]);
        }

        $isMobile = $orderSource === 'mobile';
        $metodePembayaran = $data['metode_pembayaran'] ?? 'cash';

        if ($isMobile) {
            if (!($data['user_id'] ?? null)) {
                throw ValidationException::withMessages([
                    'user_id' => ['Order mobile membutuhkan user_id (pembeli).'],
                ]);
            }
            if (!in_array($metodePembayaran, ['midtrans', 'cash'], true)) {
                throw ValidationException::withMessages([
                    'metode_pembayaran' => ['Metode pembayaran mobile hanya mendukung midtrans atau cash.'],
                ]);
            }
        } else {
            if (!($data['created_by'] ?? null)) {
                throw ValidationException::withMessages([
                    'created_by' => ['Order POS membutuhkan created_by (staf).'],
                ]);
            }
            if (!in_array($metodePembayaran, ['cash', 'qris'], true)) {
                throw ValidationException::withMessages([
                    'metode_pembayaran' => ['Metode pembayaran POS hanya mendukung tunai (cash) atau QRIS manual (qris).'],
                ]);
            }
            if ($metodePembayaran === 'qris' && !($data['payment_confirmed'] ?? false)) {
                throw ValidationException::withMessages([
                    'payment_confirmed' => ['Pembayaran QRIS belum dikonfirmasi diterima oleh staf.'],
                ]);
            }
        }

        $items = $data['items'];
        $obatsData = $this->validateAndGetObats($items);
        $hasKeras = collect($obatsData)->contains(
            fn (Obat $obat): bool => strtolower((string) $obat->jenis) === 'keras'
        );

        // Aturan resep HANYA untuk Mobile Order — POS tidak mewajibkan upload resep
        $validatedResepIds = [];
        if ($isMobile) {
            $resepIdsInput = is_array($data['resep_ids'] ?? null) ? $data['resep_ids'] : [];
            $validatedResepIds = $this->validatePrescription(
                $obatsData,
                (int) $data['user_id'],
                isset($data['resep_id']) ? (int) $data['resep_id'] : null,
                $resepIdsInput
            );
        }

        $totalHarga = $this->calculateTotal($obatsData, $items);

        if (!$isMobile && $metodePembayaran === 'cash' && array_key_exists('uang_diterima', $data) && $data['uang_diterima'] !== null) {
            if ((float) $data['uang_diterima'] < $totalHarga) {
                throw ValidationException::withMessages([
                    'uang_diterima' => ['Uang yang diterima belum mencukupi total pembayaran.'],
                ]);
            }
        }

        return DB::transaction(function () use ($data, $items, $obatsData, $totalHarga, $isMobile, $metodePembayaran, $hasKeras, $validatedResepIds): Order {
            $now = now();

            $order = Order::create([
                'user_id' => $isMobile ? $data['user_id'] : null,
                'created_by' => $isMobile ? null : $data['created_by'],
                'order_source' => $isMobile ? 'mobile' : 'pos',
                'order_code' => $this->generateOrderCode(),
                'metode_pembayaran' => $metodePembayaran,
                'total_harga' => $totalHarga,
                'status' => $isMobile ? 'diproses' : 'selesai',
                'payment_status' => $isMobile ? 'unpaid' : 'paid',
                'paid_at' => $isMobile ? null : $now,
                'completed_at' => $isMobile ? null : $now,
            ]);

            foreach ($items as $item) {
                $obat = $obatsData[$item['obat_id']];
                OrderItem::create([
                    'order_id' => $order->id,
                    'obat_id' => $obat->id,
                    'harga' => $obat->harga,
                    'qty' => $item['qty'],
                    'subtotal' => $obat->harga * $item['qty'],
                ]);
            }

            if ($isMobile) {
                // Tautkan resep milik pembeli mobile HANYA jika order mengandung obat keras
                // dengan re-verifikasi di dalam lock untuk mencegah race condition penggunaan ganda.
                if ($hasKeras && !empty($validatedResepIds)) {
                    $lockedReseps = Resep::whereIn('id', $validatedResepIds)
                        ->where('user_id', $data['user_id'])
                        ->lockForUpdate()
                        ->get();

                    if ($lockedReseps->count() !== count($validatedResepIds)) {
                        throw ValidationException::withMessages([
                            'resep_id' => ['Resep tidak ditemukan atau tidak dapat ditautkan dengan akun pembeli ini.'],
                        ]);
                    }

                    foreach ($lockedReseps as $resep) {
                        if ($resep->status !== 'disetujui') {
                            throw ValidationException::withMessages([
                                'resep_id' => ['Resep belum disetujui oleh staf. Status saat ini: ' . $resep->status],
                            ]);
                        }

                        if ($resep->order_id !== null) {
                            $linkedOrder = Order::find($resep->order_id);
                            if ($linkedOrder && $linkedOrder->status !== 'dibatalkan') {
                                throw ValidationException::withMessages([
                                    'resep_id' => ['Resep ini sudah digunakan pada pesanan lain dan tidak dapat dipakai ulang.'],
                                ]);
                            }
                        }

                        $resep->order_id = $order->id;
                        $resep->save();
                    }
                }

                // Mobile Order: reservasi stok FEFO (15 menit Midtrans, 48 jam tunai)
                $this->stockReservation->reserveForOrder($order);
            } else {
                // Offline POS: kurangi stok fisik langsung via FEFO tanpa reservasi mobile
                $this->stockReservation->deductDirectForPos($order);
            }

            return $order->fresh(['items.obat', 'user', 'createdBy', 'resep', 'reseps', 'reservation']);
        });
    }

    /**
     * Validasi items + obat: obat aktif, stok tersedia (physical - active mobile reservations).
     */
    private function validateAndGetObats(array $items): array
    {
        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Order harus memiliki minimal 1 item.'],
            ]);
        }

        $obatIds = array_unique(array_column($items, 'obat_id'));
        $obats = Obat::whereIn('id', $obatIds)->where('is_active', true)->get()->keyBy('id');

        // Agregasi qty bila item dengan obat_id sama muncul lebih dari sekali
        $qtyByObat = [];
        foreach ($items as $item) {
            $obatId = (int) $item['obat_id'];
            $qtyByObat[$obatId] = ($qtyByObat[$obatId] ?? 0) + (int) $item['qty'];
        }

        $result = [];
        foreach ($qtyByObat as $obatId => $totalQty) {
            if (!$obats->has($obatId)) {
                throw ValidationException::withMessages([
                    "items.{$obatId}" => ["Obat dengan ID {$obatId} tidak ditemukan atau tidak aktif."],
                ]);
            }

            $obat = $obats->get($obatId);
            $available = $this->stockReservation->availableStock($obatId);
            if ($available < $totalQty) {
                throw ValidationException::withMessages([
                    "items.{$obatId}" => ["Stok {$obat->nama} tidak mencukupi. Tersedia: {$available}, diminta: {$totalQty}."],
                ]);
            }

            $result[$obatId] = $obat;
        }

        return $result;
    }

    /**
     * Validasi resep untuk obat keras pada Mobile Order.
     * Hanya dipanggil ketika order_source = 'mobile'.
     *
     * Memastikan setiap obat keras pada pesanan memiliki resep yang:
     * - ada dan berstatus 'disetujui'
     * - milik pembeli yang sedang checkout
     * - terikat pada produk obat keras yang sama (obat_id cocok)
     * - belum dipakai pada pesanan aktif lainnya
     *
     * @param array<int, Obat> $obatsData
     * @param array<int|string> $resepIds
     * @return array<int> Daftar ID resep terverifikasi yang ditautkan ke pesanan
     */
    private function validatePrescription(
        array $obatsData,
        int $buyerUserId,
        ?int $resepId,
        array $resepIds = []
    ): array {
        $kerasObats = collect($obatsData)
            ->filter(fn (Obat $obat): bool => strtolower((string) $obat->jenis) === 'keras')
            ->values();

        if ($kerasObats->isEmpty()) {
            return [];
        }

        $candidateIds = collect($resepIds)
            ->push($resepId)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            throw ValidationException::withMessages([
                'resep_id' => ['Order mobile mengandung obat keras. Resep wajib diupload dan divalidasi terlebih dahulu.'],
            ]);
        }

        $reseps = Resep::with('order')
            ->whereIn('id', $candidateIds->all())
            ->get()
            ->keyBy('id');

        foreach ($candidateIds as $candidateId) {
            if (!$reseps->has($candidateId)) {
                throw ValidationException::withMessages([
                    'resep_id' => ['Resep tidak ditemukan.'],
                ]);
            }

            /** @var Resep $resep */
            $resep = $reseps->get($candidateId);

            if ((int) $resep->user_id !== $buyerUserId) {
                throw ValidationException::withMessages([
                    'resep_id' => ['Resep tidak ditemukan atau tidak dapat ditautkan dengan akun pembeli ini.'],
                ]);
            }

            if ($resep->status !== 'disetujui') {
                throw ValidationException::withMessages([
                    'resep_id' => ['Resep belum disetujui oleh staf. Status saat ini: ' . $resep->status],
                ]);
            }

            if ($resep->obat_id === null) {
                throw ValidationException::withMessages([
                    'resep_id' => ['Resep tidak terhubung dengan obat keras tertentu dan tidak dapat digunakan untuk checkout.'],
                ]);
            }

            if ($resep->order_id !== null) {
                $linkedOrder = $resep->order ?? Order::find($resep->order_id);
                if ($linkedOrder && $linkedOrder->status !== 'dibatalkan') {
                    throw ValidationException::withMessages([
                        'resep_id' => ['Resep ini sudah digunakan pada pesanan lain dan tidak dapat dipakai ulang.'],
                    ]);
                }
            }
        }

        $matchedIds = [];
        foreach ($kerasObats as $obat) {
            $matchingResep = $reseps->first(
                fn (Resep $resep): bool => (int) $resep->obat_id === (int) $obat->id
            );

            if (!$matchingResep) {
                throw ValidationException::withMessages([
                    'resep_id' => ["Obat keras {$obat->nama} membutuhkan resep yang disetujui dan sesuai dengan produk tersebut."],
                ]);
            }

            $matchedIds[] = (int) $matchingResep->id;
        }

        return array_values(array_unique($matchedIds));
    }

    private function calculateTotal(array $obatsData, array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $obat = $obatsData[$item['obat_id']];
            $total += (float) $obat->harga * (int) $item['qty'];
        }
        return $total;
    }

    private function generateOrderCode(): string
    {
        $date = now()->format('md');
        $prefix = "ORD-{$date}-";

        $lastOrder = Order::where('order_code', 'LIKE', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->lockForUpdate()
            ->first();

        $sequence = ($lastOrder ? (int) substr($lastOrder->order_code, -3) : 0) + 1;

        return $prefix . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Daftar order dengan filter opsional user_id, status, order_source (mobile|pos), search, dan rentang tanggal.
     */
    public function getAllOrders(
        $userId = null,
        $status = null,
        int $perPage = 15,
        ?string $orderSource = null,
        ?string $search = null,
        ?string $startDate = null,
        ?string $endDate = null
    ) {
        // Sinkronisasi otomatis pesanan unpaid yang melewati batas waktu pembayaran
        $this->stockReservation->releaseExpiredReservations($userId !== null ? (int) $userId : null);

        $query = Order::with(['user', 'createdBy', 'items.obat', 'resep', 'reservation']);

        if ($userId) {
            $query->where('user_id', $userId);
        }
        if ($status) {
            $query->where('status', $status);
        }
        if ($orderSource && in_array($orderSource, ['mobile', 'pos'], true)) {
            $query->where('order_source', $orderSource);
        }
        if (!empty($startDate)) {
            $query->whereDate('created_at', '>=', $startDate);
        }
        if (!empty($endDate)) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        $keyword = trim((string) ($search ?? ''));
        if ($keyword !== '') {
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $pattern = '%' . $escaped . '%';

            $query->where(function ($q) use ($operator, $pattern) {
                $q->where('order_code', $operator, $pattern)
                    ->orWhereHas('user', fn ($u) => $u->where('username', $operator, $pattern))
                    ->orWhereHas('createdBy', fn ($u) => $u->where('username', $operator, $pattern));
            });
        }

        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate($perPage);
    }

    public function getOrderById(int $orderId, $userId = null): Order
    {
        $order = Order::with(['user', 'createdBy', 'items.obat', 'resep', 'reservation'])->findOrFail($orderId);

        if ($userId && (int) $order->user_id !== (int) $userId) {
            throw ValidationException::withMessages([
                'order_id' => ['Anda tidak memiliki akses ke order ini.'],
            ]);
        }

        $this->stockReservation->expireOrderIfNeeded($order);

        return $order;
    }

    /**
     * Periksa & batalkan order secara otomatis bila batas waktu pembayaran sudah lewat.
     */
    public function expireOrderIfNeeded(Order $order): bool
    {
        return $this->stockReservation->expireOrderIfNeeded($order);
    }

    /**
     * Update status order sesuai transisi kanonis (diproses -> siap_diambil -> selesai / dibatalkan).
     */
    public function updateOrderStatus(int $orderId, string $newStatus, int $updatedBy): Order
    {
        $order = Order::findOrFail($orderId);
        $this->validateStatusTransition($order->status, $newStatus);

        if ($newStatus === 'selesai' && $order->payment_status !== 'paid') {
            throw ValidationException::withMessages([
                'payment_status' => ['Pesanan belum lunas tidak dapat diselesaikan. Konfirmasi pembayaran terlebih dahulu.'],
            ]);
        }

        $order->status = $newStatus;
        if ($newStatus === 'selesai') {
            $order->completed_at = now();
        }
        $order->save();

        $this->notifikasiService->notifyOrderStatusChanged($order);

        return $order->fresh(['user', 'createdBy', 'items.obat', 'resep', 'reservation']);
    }

    private function validateStatusTransition(string $currentStatus, string $newStatus): void
    {
        $validTransitions = [
            'diproses' => ['siap_diambil', 'dibatalkan'],
            'siap_diambil' => ['selesai', 'dibatalkan'],
            'selesai' => [],
            'dibatalkan' => [],
        ];

        if (!in_array($newStatus, $validTransitions[$currentStatus] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => ["Tidak bisa mengubah status dari '{$currentStatus}' ke '{$newStatus}'."],
            ]);
        }
    }

    /**
     * Konfirmasi pembayaran Mobile Order (idempotent): potong stok fisik dari batch tereservasi.
     */
    public function confirmPayment(Order $order): Order
    {
        $this->stockReservation->confirmPayment($order);
        return $order->fresh(['user', 'createdBy', 'items.obat', 'resep', 'reservation']);
    }

    /**
     * Batalkan Mobile Order dan lepaskan reservasi stok (tanpa double release).
     */
    public function cancelOrder(Order $order): Order
    {
        $cancelledOrder = DB::transaction(function () use ($order): Order {
            $locked = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (!in_array($locked->status, ['diproses'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Order dengan status ' . $locked->status . ' tidak bisa dibatalkan.'],
                ]);
            }

            $this->stockReservation->releaseReservation($locked);

            $locked->status = 'dibatalkan';
            $locked->save();

            return $locked->fresh(['user', 'createdBy', 'items.obat', 'resep', 'reservation']);
        });

        $this->notifikasiService->notifyOrderStatusChanged($cancelledOrder);

        return $cancelledOrder;
    }
}
