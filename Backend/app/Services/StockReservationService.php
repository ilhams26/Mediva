<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Order;
use App\Models\PergerakanStok;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * StockReservationService — Manajemen alokasi FEFO, reservasi Mobile Order,
 * dan pemotongan stok fisik langsung untuk Offline POS.
 *
 * Konsep Dasar:
 *   available_stock = physical_stock (batch aktif non-expired) - reserved_stock (mobile active)
 *
 * Mobile Order:
 *   - reserveForOrder(): reservasi FEFO (Midtrans: 15 menit, Tunai: 48 jam)
 *   - confirmPayment(): potong fisik dari batch tereservasi + catat PergerakanStok (idempotent)
 *   - releaseReservation() / releaseExpiredReservations(): lepaskan reservasi tanpa double release
 *
 * Offline POS:
 *   - deductDirectForPos(): potong fisik langsung FEFO dengan lockForUpdate() tanpa reservasi 15m/48j,
 *     tetap menghormati stok yang sedang direservasi oleh Mobile Order agar tidak oversell.
 */
class StockReservationService
{
    public const DURASI_MIDTRANS_DETIK = 15 * 60;
    public const DURASI_TUNAI_DETIK = 48 * 3600;

    /**
     * Stok tersedia = jumlah_sisa batch aktif (expired_date >= hari ini)
<<<<<<< HEAD
     * dikurangi jumlah yang masih di-reserve (status 'reserved').
     */
    public function availableStock(int $obatId): int
    {
        $today = now()->toDateString();

        $activeBatchIds = Batch::where('obat_id', $obatId)
            ->where('expired_date', '>=', $today)
            ->pluck('id');

        if ($activeBatchIds->isEmpty()) {
            return 0;
        }

        $physical = Batch::whereIn('id', $activeBatchIds)->sum('jumlah_sisa');

        $reserved = StockReservationItem::query()
            ->join('stock_reservations', 'stock_reservation_items.reservation_id', '=', 'stock_reservations.id')
            ->where('stock_reservations.status', 'reserved')
            ->whereIn('stock_reservation_items.batch_id', $activeBatchIds)
            ->sum('stock_reservation_items.jumlah');

        return max(0, (int) $physical - (int) $reserved);
=======
     * dikurangi jumlah yang masih di-reserve (status 'reserved' dan belum expired).
     */
    public function availableStock(int $obatId): int
    {
        return $this->availableStockForObatIds([$obatId])[$obatId] ?? 0;
    }

    /**
     * Hitung stok tersedia secara batch untuk sekumpulan ID obat menggunakan agregasi SQL (GROUP BY obat_id)
     * agar jumlah query tidak bertambah secara linear mengikuti jumlah obat.
     *
     * Rumus tetap identik dengan availableStock():
     *   max(0, SUM(batch aktif belum kedaluwarsa) - SUM(item reservasi aktif belum kedaluwarsa))
     *
     * @param  array<int, int|string>  $obatIds
     * @return array<int, int> Map `[obat_id => available_stock]`
     */
    public function availableStockForObatIds(array $obatIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $obatIds),
            static fn (int $id): bool => $id > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $today = now()->toDateString();
        $now = now();
        $stockMap = array_fill_keys($ids, 0);

        foreach (array_chunk($ids, 500) as $chunkIds) {
            $physicalByObat = Batch::query()
                ->whereIn('obat_id', $chunkIds)
                ->where('expired_date', '>=', $today)
                ->groupBy('obat_id')
                ->selectRaw('obat_id, COALESCE(SUM(jumlah_sisa), 0) as total_physical')
                ->pluck('total_physical', 'obat_id');

            if ($physicalByObat->isEmpty()) {
                continue;
            }

            $obatIdsWithActiveBatches = $physicalByObat->keys()
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $reservedByObat = StockReservationItem::query()
                ->join('batches', 'stock_reservation_items.batch_id', '=', 'batches.id')
                ->join('stock_reservations', 'stock_reservation_items.reservation_id', '=', 'stock_reservations.id')
                ->whereIn('batches.obat_id', $obatIdsWithActiveBatches)
                ->where('batches.expired_date', '>=', $today)
                ->where('stock_reservations.status', 'reserved')
                ->where(function ($q) use ($now) {
                    $q->whereNull('stock_reservations.expires_at')
                        ->orWhere('stock_reservations.expires_at', '>', $now);
                })
                ->groupBy('batches.obat_id')
                ->selectRaw('batches.obat_id as obat_id, COALESCE(SUM(stock_reservation_items.jumlah), 0) as total_reserved')
                ->pluck('total_reserved', 'obat_id');

            foreach ($obatIdsWithActiveBatches as $obatId) {
                $physical = (int) ($physicalByObat[$obatId] ?? 0);
                $reserved = (int) ($reservedByObat[$obatId] ?? 0);
                $stockMap[$obatId] = max(0, $physical - $reserved);
            }
        }

        return $stockMap;
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
    }

    /**
     * Buat reservasi stok FEFO untuk Mobile Order.
     */
    public function reserveForOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $reservation = StockReservation::create([
                'order_id' => $order->id,
                'status' => 'reserved',
                'expires_at' => now()->addSeconds($this->durasiReservasi($order)),
            ]);

            $items = $order->items()->get();
            foreach ($items as $item) {
                $this->allocateBatch($reservation, (int) $item->obat_id, (int) $item->qty);
            }
        });
    }

    /**
     * Potong stok fisik secara langsung & atomik (FEFO) untuk Offline POS.
     * Tidak membuat baris reservasi mobile 15m/48j, namun tetap menghormati stok
     * yang sedang direservasi mobile agar tidak terjadi overselling.
     *
     * @throws ValidationException
     */
    public function deductDirectForPos(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $today = now()->toDateString();
            $items = $order->items()->get();

            foreach ($items as $item) {
                $obatId = (int) $item->obat_id;
                $qty = (int) $item->qty;

                $batches = Batch::where('obat_id', $obatId)
                    ->where('expired_date', '>=', $today)
                    ->where('jumlah_sisa', '>', 0)
                    ->orderBy('expired_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();

                $reservedByBatch = $this->getReservedByBatchIds($batches->pluck('id')->all());

                $totalAvailable = 0;
                foreach ($batches as $batch) {
                    $totalAvailable += max(0, (int) $batch->jumlah_sisa - (int) ($reservedByBatch[$batch->id] ?? 0));
                }

                if ($totalAvailable < $qty) {
                    throw ValidationException::withMessages([
                        'items' => ["Stok obat ID {$obatId} tidak mencukupi. Tersedia: {$totalAvailable}, diminta: {$qty}."],
                    ]);
                }

                $remaining = $qty;
                foreach ($batches as $batch) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $batchReserved = (int) ($reservedByBatch[$batch->id] ?? 0);
                    $batchAvailable = max(0, (int) $batch->jumlah_sisa - $batchReserved);
                    if ($batchAvailable <= 0) {
                        continue;
                    }

                    $deduct = min($remaining, $batchAvailable);
                    $batch->jumlah_sisa -= $deduct;
                    $batch->save();

                    PergerakanStok::create([
                        'obat_id' => $batch->obat_id,
                        'batch_id' => $batch->id,
                        'tipe' => 'keluar',
                        'jumlah' => $deduct,
                        'sumber' => 'pos',
                        'referensi_id' => $order->id,
                        'keterangan' => "Penjualan POS {$order->order_code} ({$order->metode_pembayaran})",
                        'created_by' => $order->created_by,
                    ]);

                    $remaining -= $deduct;
                }

                if ($remaining > 0) {
                    throw new \RuntimeException("Stok tidak mencukupi untuk obat ID {$obatId}. Kurang: {$remaining}");
                }
            }
        });
    }

    /**
     * Durasi holding berdasarkan metode pembayaran Mobile Order.
     * - Midtrans: 15 menit
     * - Tunai saat pengambilan: 48 jam
     */
    public function durasiReservasi(Order $order): int
    {
        return $order->metode_pembayaran === 'midtrans'
            ? self::DURASI_MIDTRANS_DETIK
            : self::DURASI_TUNAI_DETIK;
    }

    /**
     * Konfirmasi pembayaran Mobile Order (idempotent):
     * keluarkan stok fisik dari batch tereservasi + tandai reservation 'confirmed' + set paid.
     */
    public function confirmPayment(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $reservation = $order->reservation()->lockForUpdate()->first();

            if (!$reservation || $reservation->status !== 'reserved') {
                throw ValidationException::withMessages([
                    'order_id' => ['Status pesanan atau reservasi tidak valid untuk konfirmasi pembayaran.'],
                ]);
            }

<<<<<<< HEAD
=======
            if ($reservation->expires_at && $reservation->expires_at->lte(now())) {
                $reservation->status = 'expired';
                $reservation->save();

                if ($order->status === 'diproses' && $order->payment_status === 'unpaid') {
                    $order->status = 'dibatalkan';
                    $order->save();
                }

                throw ValidationException::withMessages([
                    'order_id' => ['Batas waktu pembayaran pesanan telah kedaluwarsa dan pesanan dibatalkan.'],
                ]);
            }

>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
            $reservationItems = $reservation->items()->get();
            foreach ($reservationItems as $item) {
                $batch = Batch::where('id', $item->batch_id)->lockForUpdate()->first();
                if (!$batch) {
                    continue;
                }

                if ($batch->jumlah_sisa < $item->jumlah) {
                    throw ValidationException::withMessages([
                        'items' => ["Stok fisik batch {$batch->batch_number} tidak mencukupi untuk konfirmasi pembayaran."],
                    ]);
                }

                $batch->jumlah_sisa -= $item->jumlah;
                $batch->save();

                PergerakanStok::create([
                    'obat_id' => $batch->obat_id,
                    'batch_id' => $batch->id,
                    'tipe' => 'keluar',
                    'jumlah' => $item->jumlah,
                    'sumber' => 'order_payment_confirmed',
                    'referensi_id' => $order->id,
                    'keterangan' => "Konfirmasi pembayaran order {$order->order_code}",
                    'created_by' => $order->created_by,
                ]);
            }

            $reservation->status = 'confirmed';
            $reservation->save();

            $order->payment_status = 'paid';
            $order->paid_at = now();
            $order->save();
        });
    }

    /**
     * Lepaskan reservasi Mobile Order tanpa mengeluarkan stok fisik (idempotent / no double release).
     */
    public function releaseReservation(Order $order): void
    {
        $reservation = $order->reservation()->lockForUpdate()->first();

        if (!$reservation || $reservation->status !== 'reserved') {
            return;
        }

        $reservation->status = 'released';
        $reservation->save();
    }

    /**
<<<<<<< HEAD
     * Proses semua reservasi Mobile Order yang sudah melewati expires_at.
     *
     * @return int jumlah reservasi yang ditandai expired
     */
    public function releaseExpiredReservations(): int
    {
        $now = now();

        return DB::transaction(function () use ($now): int {
            $expired = StockReservation::where('status', 'reserved')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $now)
                ->lockForUpdate()
                ->get();
=======
     * Proses semua reservasi Mobile Order yang sudah melewati expires_at
     * sekaligus membatalkan pesanan unpaid yang kedaluwarsa secara idempotent.
     *
     * @return int jumlah reservasi/pesanan kedaluwarsa yang diproses
     */
    public function releaseExpiredReservations(?int $userId = null): int
    {
        $now = now();
        $cancelledOrders = [];

        $processedCount = DB::transaction(function () use ($now, $userId, &$cancelledOrders): int {
            $expiredQuery = StockReservation::with('order')
                ->where('status', 'reserved')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $now);

            if ($userId !== null) {
                $expiredQuery->whereHas('order', fn ($q) => $q->where('user_id', $userId));
            }

            $expired = $expiredQuery->lockForUpdate()->get();
            $count = 0;
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

            foreach ($expired as $reservation) {
                $reservation->status = 'expired';
                $reservation->save();
<<<<<<< HEAD
            }

            return $expired->count();
        });
=======
                $count++;

                $order = $reservation->order;
                if (
                    $order &&
                    $order->order_source === 'mobile' &&
                    $order->status === 'diproses' &&
                    $order->payment_status === 'unpaid'
                ) {
                    $order->status = 'dibatalkan';
                    $order->save();
                    $cancelledOrders[$order->id] = $order;
                }
            }

            // Rekonsiliasi pesanan mobile unpaid yang reservasinya sudah berstatus 'expired'
            // atau melewati durasi pembayaran namun status order masih 'diproses'.
            $midtransCutoff = $now->copy()->subSeconds(self::DURASI_MIDTRANS_DETIK);
            $cashCutoff = $now->copy()->subSeconds(self::DURASI_TUNAI_DETIK);

            $staleOrdersQuery = Order::where('order_source', 'mobile')
                ->where('status', 'diproses')
                ->where('payment_status', 'unpaid')
                ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
                ->where(function ($q) use ($midtransCutoff, $cashCutoff) {
                    $q->whereHas('reservation', fn ($r) => $r->where('status', 'expired'))
                        ->orWhere(function ($noRes) use ($midtransCutoff, $cashCutoff) {
                            $noRes->whereDoesntHave('reservation')
                                ->where(function ($timeCheck) use ($midtransCutoff, $cashCutoff) {
                                    $timeCheck->where(function ($m) use ($midtransCutoff) {
                                        $m->where('metode_pembayaran', 'midtrans')
                                            ->where('created_at', '<=', $midtransCutoff);
                                    })->orWhere(function ($c) use ($cashCutoff) {
                                        $c->where('metode_pembayaran', 'cash')
                                            ->where('created_at', '<=', $cashCutoff);
                                    });
                                });
                        });
                });

            $staleOrders = $staleOrdersQuery->lockForUpdate()->get();
            foreach ($staleOrders as $staleOrder) {
                $staleOrder->status = 'dibatalkan';
                $staleOrder->save();
                if (!isset($cancelledOrders[$staleOrder->id])) {
                    $cancelledOrders[$staleOrder->id] = $staleOrder;
                    $count++;
                }
            }

            return $count;
        });

        if (!empty($cancelledOrders)) {
            $notifikasiService = app(NotifikasiService::class);
            foreach ($cancelledOrders as $order) {
                if ($order->user_id) {
                    $notifikasiService->createNotification(
                        (int) $order->user_id,
                        'Pesanan Kedaluwarsa',
                        "Pesanan {$order->order_code} otomatis dibatalkan karena melewati batas waktu pembayaran.",
                        'order',
                        (int) $order->id
                    );
                }
            }
        }

        return $processedCount;
    }

    /**
     * Periksa apakah satu pesanan Mobile Order sudah kedaluwarsa; jika ya, tandai expired & batalkan otomatis.
     */
    public function expireOrderIfNeeded(Order $order): bool
    {
        if (
            !$order->exists ||
            $order->order_source !== 'mobile' ||
            $order->status !== 'diproses' ||
            $order->payment_status !== 'unpaid'
        ) {
            return false;
        }

        $now = now();
        $reservation = $order->relationLoaded('reservation')
            ? $order->reservation
            : $order->reservation()->first();

        $isExpired = false;
        if ($reservation) {
            $isExpired = $reservation->status === 'expired'
                || ($reservation->status === 'reserved' && $reservation->expires_at !== null && $reservation->expires_at->lte($now));
        } elseif ($order->created_at) {
            $isExpired = $order->created_at->copy()->addSeconds($this->durasiReservasi($order))->lte($now);
        }

        if (!$isExpired) {
            return false;
        }

        $didCancel = DB::transaction(function () use ($order): bool {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if (!$lockedOrder || $lockedOrder->status !== 'diproses' || $lockedOrder->payment_status !== 'unpaid') {
                return false;
            }

            $lockedRes = $lockedOrder->reservation()->lockForUpdate()->first();
            if ($lockedRes && $lockedRes->status === 'reserved') {
                $lockedRes->status = 'expired';
                $lockedRes->save();
            }

            $lockedOrder->status = 'dibatalkan';
            $lockedOrder->save();

            return true;
        });

        if ($didCancel) {
            $order->refresh();
            $order->load(['reservation']);

            if ($order->user_id) {
                app(NotifikasiService::class)->createNotification(
                    (int) $order->user_id,
                    'Pesanan Kedaluwarsa',
                    "Pesanan {$order->order_code} otomatis dibatalkan karena melewati batas waktu pembayaran.",
                    'order',
                    (int) $order->id
                );
            }
        }

        return $didCancel;
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
    }

    /**
     * Alokasi reservasi FEFO per batch untuk Mobile Order dengan row lock dan perhitungan
     * sisa tersedia per batch (jumlah_sisa - jumlah sudah direservasi pada batch tersebut).
     *
     * @throws ValidationException
     */
    private function allocateBatch(StockReservation $reservation, int $obatId, int $qty): void
    {
        $today = now()->toDateString();

        $batches = Batch::where('obat_id', $obatId)
            ->where('expired_date', '>=', $today)
            ->where('jumlah_sisa', '>', 0)
            ->orderBy('expired_date', 'asc')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();

        $reservedByBatch = $this->getReservedByBatchIds($batches->pluck('id')->all());

        $totalAvailable = 0;
        foreach ($batches as $batch) {
            $totalAvailable += max(0, (int) $batch->jumlah_sisa - (int) ($reservedByBatch[$batch->id] ?? 0));
        }

        if ($totalAvailable < $qty) {
            throw ValidationException::withMessages([
                'items' => ["Stok obat ID {$obatId} tidak mencukupi. Tersedia: {$totalAvailable}, diminta: {$qty}."],
            ]);
        }

        $remaining = $qty;
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $batchReserved = (int) ($reservedByBatch[$batch->id] ?? 0);
            $batchAvailable = max(0, (int) $batch->jumlah_sisa - $batchReserved);
            if ($batchAvailable <= 0) {
                continue;
            }

            $deduct = min($remaining, $batchAvailable);
            StockReservationItem::create([
                'reservation_id' => $reservation->id,
                'batch_id' => $batch->id,
                'jumlah' => $deduct,
            ]);
            $remaining -= $deduct;
        }

        if ($remaining > 0) {
            throw new \RuntimeException("Stok tidak mencukupi untuk obat ID {$obatId}. Kurang: {$remaining}");
        }
    }

    /**
     * Ambil total jumlah stok yang sedang berstatus 'reserved' per batch_id.
     *
     * @param array<int> $batchIds
     * @return array<int, int>
     */
    private function getReservedByBatchIds(array $batchIds): array
    {
        if (empty($batchIds)) {
            return [];
        }

        return StockReservationItem::query()
            ->join('stock_reservations', 'stock_reservation_items.reservation_id', '=', 'stock_reservations.id')
            ->where('stock_reservations.status', 'reserved')
            ->whereIn('stock_reservation_items.batch_id', $batchIds)
            ->groupBy('stock_reservation_items.batch_id')
            ->selectRaw('stock_reservation_items.batch_id, SUM(stock_reservation_items.jumlah) as total_reserved')
            ->pluck('total_reserved', 'batch_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
