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

            foreach ($expired as $reservation) {
                $reservation->status = 'expired';
                $reservation->save();
            }

            return $expired->count();
        });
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
