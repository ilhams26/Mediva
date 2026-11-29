<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatePosTransactionRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use App\Traits\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

/**
 * KasirController — Offline POS Kasir (Staf only).
 *
 * Menyimpan transaksi langsung di apotek:
 * - order_source = 'pos', user_id = NULL, created_by = staf
 * - Metode pembayaran: 'cash' (tunai) atau 'qris' (QRIS statis manual, tanpa Midtrans)
 * - Tidak mewajibkan upload resep mobile (obat keras diperiksa resep fisik langsung oleh staf)
 * - Tidak memakai reservasi mobile 15m/48j — stok fisik dikurangi langsung via FEFO dalam DB transaction
 */
class KasirController extends Controller
{
    use ApiResponse;

    public function __construct(private OrderService $orderService)
    {
    }

    public function store(CreatePosTransactionRequest $request): JsonResponse
    {
        if ($request->user()->role !== 'staf') {
            return $this->error('Akses ditolak. Hanya role staf yang dapat melakukan transaksi POS.', 403);
        }

        $validated = $request->validated();
        $method = $validated['metode_pembayaran'];

        $data = [
            'user_id' => null,
            'created_by' => $request->user()->id,
            'order_source' => 'pos',
            'items' => $validated['items'],
            'metode_pembayaran' => $method,
            'uang_diterima' => $method === 'cash' ? (float) ($validated['uang_diterima'] ?? 0) : null,
            'payment_confirmed' => $method === 'qris' ? (bool) ($validated['payment_confirmed'] ?? false) : true,
        ];

        try {
            $order = $this->orderService->createOrder($data);
        } catch (\RuntimeException $e) {
            return $this->error('Stok tidak mencukupi untuk sebagian obat pesanan.', 422);
        } catch (QueryException $e) {
            if ($method === 'qris' && str_contains($e->getMessage(), 'orders_metode_pembayaran_check')) {
                return $this->error(
                    'Skema database belum mendukung metode pembayaran QRIS. Jalankan migration penambahan nilai qris terlebih dahulu.',
                    422
                );
            }
            throw $e;
        }

        $payload = (new OrderResource($order))->toArray($request);

        if ($method === 'cash') {
            $uangDiterima = (float) $validated['uang_diterima'];
            $payload['uang_diterima'] = $uangDiterima;
            $payload['kembalian'] = max(0, $uangDiterima - (float) $order->total_harga);
        }

        return $this->created($payload, 'Transaksi POS berhasil disimpan.');
    }
}
