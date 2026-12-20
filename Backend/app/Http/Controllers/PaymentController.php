<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PaymentService;
use App\Traits\ApiResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    use ApiResponse;

    public function __construct(private PaymentService $paymentService)
    {
    }

    /**
     * POST /api/orders/{id}/pay — Buat token Midtrans Snap untuk Mobile Order.
     * Role: pembeli (miliknya) atau staf operasional. Admin ditolak.
     * Transaksi POS dan QRIS manual TIDAK boleh memakai Midtrans.
     */
    public function initiate(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        try {
            $order = Order::with(['user', 'items.obat', 'resep', 'reservation'])->findOrFail($id);
        } catch (ModelNotFoundException) {
            return $this->notFound('Order tidak ditemukan.');
        }

        $isOwner = $user->role === 'pembeli' && (int) $order->user_id === (int) $user->id;
        $isStaff = $user->role === 'staf';

        if (!$isOwner && !$isStaff) {
            return $this->forbidden('Akses ditolak. Anda tidak memiliki izin untuk memproses pembayaran order ini.');
        }

        if ($order->order_source !== 'mobile' || $order->metode_pembayaran !== 'midtrans') {
            return $this->error(
                'Pembayaran Midtrans hanya berlaku untuk Mobile Order dengan metode pembayaran Midtrans.',
                422
            );
        }

        try {
            $result = $this->paymentService->initiate($order, $this->resolveRequestBaseUrl($request));
        } catch (\Exception $e) {
            Log::warning('Midtrans initiate failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            $msg = str_contains(strtolower($e->getMessage()), 'kedaluwarsa') ||
                str_contains(strtolower($e->getMessage()), 'dibatalkan')
                ? $e->getMessage()
                : 'Gagal membuat token pembayaran Midtrans. Silakan coba lagi.';

            return $this->error($msg, 422);
        }

        return $this->success($result, 'Token pembayaran Midtrans berhasil dibuat.');
    }

    /**
     * POST /api/payment/midtrans/callback — Midtrans webhook notification.
     * Verifikasi signature -> proses notifikasi -> konfirmasi pembayaran order.
     */
    public function callback(Request $request): JsonResponse
    {
        $notification = $request->all();

        $result = $this->paymentService->handleNotification($notification);

        if ($result['status'] === 'invalid_signature') {
            return response()->json(['status' => 'failed'], 403);
        }

        // Selalu balas cepat (2xx) agar Midtrans tidak retry terus
        return response()->json(['status' => 'success'], 200);
    }

    /**
     * GET /payment/finish & GET /payment/error — Halaman redirect setelah pembayaran Midtrans.
     * Bersifat read-only/informasional (status akhir tetap diverifikasi melalui webhook).
     */
    public function redirectResult(Request $request): View
    {
        $orderCode = trim((string) $request->query('order_id', ''));
        $orderCode = substr($orderCode, 0, 64);

        $transactionStatus = strtolower(trim((string) $request->query('transaction_status', '')));
        $statusCode = trim((string) $request->query('status_code', ''));
        $isErrorRoute = $request->routeIs('payment.midtrans.error');

        if ($isErrorRoute || in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'], true)) {
            $state = 'error';
            $title = 'Pembayaran Belum Selesai';
            $subtitle = 'Pembayaran dibatalkan atau belum berhasil diproses. Silakan kembali ke aplikasi Mediva untuk memeriksa status pesanan Anda.';
        } elseif ($transactionStatus === 'pending' || $statusCode === '201') {
            $state = 'pending';
            $title = 'Menunggu Pembayaran';
            $subtitle = 'Pembayaran Anda masih menunggu penyelesaian. Selesaikan pembayaran sebelum batas waktu berakhir, lalu cek status di aplikasi Mediva.';
        } else {
            $state = 'success';
            $title = 'Pembayaran Berhasil';
            $subtitle = 'Terima kasih, pembayaran Anda telah diterima. Silakan tutup halaman ini dan kembali ke aplikasi Mediva.';
        }

        return view('payment-result', [
            'state' => $state,
            'title' => $title,
            'subtitle' => $subtitle,
            'orderCode' => $orderCode,
        ]);
    }

    /**
     * Resolve origin URL request aktif dengan dukungan header reverse proxy HTTPS (ngrok, dll.).
     */
    private function resolveRequestBaseUrl(Request $request): string
    {
        $baseUrl = $request->getSchemeAndHttpHost();
        $forwardedProto = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto', ''))[0]));

        if ($forwardedProto === 'https' && str_starts_with($baseUrl, 'http://')) {
            $baseUrl = 'https://' . substr($baseUrl, 7);
        }

        return rtrim($baseUrl, '/');
    }
}
