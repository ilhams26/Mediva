<?php

namespace App\Services;

use App\Models\Order;
use App\Services\OrderService;
use Exception;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;
use Midtrans\Transaction;

/**
 * PaymentService — Payment gateway Midtrans (Fase 6).
 *
 * - initiate(): generate Snap token + redirect URL untuk order.
 * - verifySignature(): verifikasi signature webhook
 *   SHA512(order_id + status_code + gross_amount + serverKey) === signature_key.
 * - handleNotification(): verifikasi -> cek status via Midtrans API -> konfirmasi bayar.
 */
class PaymentService
{
    public function __construct(private OrderService $orderService)
    {
    }

    /**
     * Inisialisasi konfigurasi statis Midtrans SDK agar bersih di setiap panggilan.
     */
    private function configureMidtrans(bool $withNotificationUrl = false): void
    {
        Config::$serverKey = (string) config('midtrans.server_key');
        Config::$clientKey = (string) config('midtrans.client_key');
        Config::$isProduction = (bool) config('midtrans.is_production', false);
        Config::$isSanitized = true;
        Config::$is3ds = true;
        Config::$curlOptions = [];
        Config::$appendNotifUrl = null;
        Config::$overrideNotifUrl = null;

        if ($withNotificationUrl) {
            $notifUrl = trim((string) config('midtrans.notification_url', ''));
            if ($notifUrl !== '') {
                Config::$overrideNotifUrl = $notifUrl;
            }
        }
    }

    /**
     * Bangun URL redirection Snap Midtrans dari token yang ada.
     */
    private function buildSnapRedirectUrl(string $snapToken): string
    {
        $base = config('midtrans.is_production', false)
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        return $base . '/snap/v4/redirection/' . $snapToken;
    }

    /**
     * Ekstrak origin (`scheme://host[:port]`) dari URL valid.
     */
    private function extractOrigin(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $origin = $scheme . '://' . $parts['host'];
        if (! empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }

    /**
     * Tentukan URL callback redirect (`finish` & `error`) untuk Midtrans Snap.
     * Prioritas:
     * 1. Config eksplisit `midtrans.finish_url` / `midtrans.error_url`
     * 2. Origin dari request API aktif (`$requestBaseUrl`)
     * 3. Origin dari `midtrans.notification_url`
     * 4. Origin dari `app.url`
     *
     * @return array<string, string>
     */
    private function resolveCallbackUrls(?string $requestBaseUrl = null): array
    {
        $origin = $this->extractOrigin((string) ($requestBaseUrl ?? ''))
            ?? $this->extractOrigin((string) config('midtrans.notification_url', ''))
            ?? $this->extractOrigin((string) config('app.url', ''));

        $finishUrl = trim((string) config('midtrans.finish_url', ''));
        if ($finishUrl === '' && $origin !== null) {
            $finishUrl = $origin . '/payment/finish';
        }

        $errorUrl = trim((string) config('midtrans.error_url', ''));
        if ($errorUrl === '' && $origin !== null) {
            $errorUrl = $origin . '/payment/error';
        }

        $callbacks = [];
        if ($finishUrl !== '') {
            $callbacks['finish'] = $finishUrl;
        }
        if ($errorUrl !== '') {
            $callbacks['error'] = $errorUrl;
        }

        return $callbacks;
    }

    /**
     * Buat transaksi Snap untuk order (jika belum dibayar).
     *
     * @return array{snap_token: string, redirect_url: string, transaction_id: string|null, status: string}
     */
    public function initiate(Order $order, ?string $requestBaseUrl = null): array
    {
        if ($order->payment_status === 'paid') {
            return [
                'snap_token' => (string) ($order->snap_token ?? ''),
                'redirect_url' => '',
                'transaction_id' => $order->midtrans_transaction_id,
                'status' => 'paid',
            ];
        }

        if ($order->exists) {
            $this->orderService->expireOrderIfNeeded($order);
        }

        if ($order->status === 'dibatalkan') {
            throw new Exception('Pesanan telah kedaluwarsa atau dibatalkan. Silakan buat pesanan baru.');
        }

        if (! empty($order->snap_token)) {
            $existingToken = (string) $order->snap_token;

            return [
                'snap_token' => $existingToken,
                'redirect_url' => $this->buildSnapRedirectUrl($existingToken),
                'transaction_id' => $order->midtrans_transaction_id,
                'status' => 'pending',
            ];
        }

        $response = $this->createSnapToken($order, $requestBaseUrl);

        $transactionId = isset($response->transaction_id) ? (string) $response->transaction_id : null;
        $order->snap_token = (string) $response->token;
        if ($transactionId !== null && $transactionId !== '') {
            $order->midtrans_transaction_id = $transactionId;
        }
        $order->save();

        $snapToken = (string) $response->token;
        $redirectUrl = isset($response->redirect_url) && trim((string) $response->redirect_url) !== ''
            ? (string) $response->redirect_url
            : $this->buildSnapRedirectUrl($snapToken);

        return [
            'snap_token' => $snapToken,
            'redirect_url' => $redirectUrl,
            'transaction_id' => $order->midtrans_transaction_id,
            'status' => 'pending',
        ];
    }

    /**
     * Generate Midtrans Snap token untuk order.
     */
    private function createSnapToken(Order $order, ?string $requestBaseUrl = null)
    {
        $this->configureMidtrans(true);

        $grossAmount = (int) round((float) $order->total_harga);

        $expiryMinutes = 15;
        $reservation = $order->relationLoaded('reservation')
            ? $order->reservation
            : ($order->exists ? $order->reservation()->first() : null);

        if ($reservation && $reservation->expires_at) {
            $remainingSeconds = now()->diffInSeconds($reservation->expires_at, false);
            if ($remainingSeconds <= 0) {
                throw new Exception('Batas waktu pembayaran pesanan telah kedaluwarsa. Silakan buat pesanan baru.');
            }
            $expiryMinutes = max(1, min(15, (int) ceil($remainingSeconds / 60)));
        }

        $transactionData = [
            'transaction_details' => [
                'order_id' => (string) $order->order_code,
                'gross_amount' => $grossAmount,
            ],
            'customer_details' => [
                'first_name' => (string) ($order->user?->username ?? 'Pelanggan Mediva'),
                'phone' => (string) ($order->user?->no_hp ?? ''),
            ],
            'expiry' => [
                'unit' => 'minutes',
                'duration' => $expiryMinutes,
            ],
        ];

        $callbacks = $this->resolveCallbackUrls($requestBaseUrl);
        if ($callbacks !== []) {
            $transactionData['callbacks'] = $callbacks;
        }

        $response = Snap::createTransaction($transactionData);

        if (empty($response->token)) {
            throw new Exception('Gagal membuat token Snap Midtrans.');
        }

        return $response;
    }

    /**
     * Verifikasi signature webhook Midtrans.
     *
     * SHA512(order_id + status_code + gross_amount + serverKey) === signature_key
     */
    public function verifySignature(array $notification): bool
    {
        $serverKey = (string) config('midtrans.server_key');

        if ($serverKey === '') {
            return false;
        }

        $orderId = (string) ($notification['order_id'] ?? '');
        $statusCode = (string) ($notification['status_code'] ?? '');
        $rawGross = (string) ($notification['gross_amount'] ?? '');
        $formattedGross = isset($notification['gross_amount'])
            ? sprintf('%.2f', (float) $notification['gross_amount'])
            : '0.00';
        $signatureKey = (string) ($notification['signature_key'] ?? '');

        if ($signatureKey === '') {
            return false;
        }

        $candidates = array_unique(array_filter([$rawGross, $formattedGross], fn (string $v) => $v !== ''));
        foreach ($candidates as $grossAmount) {
            $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
            if (hash_equals($expected, $signatureKey)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Proses notifikasi Midtrans:
     * verifikasi signature -> cek status transaksi -> konfirmasi pembayaran order.
     *
     * @param array $notification
     * @return array{status: string, message?: string}
     */
    public function handleNotification(array $notification): array
    {
        if (! $this->verifySignature($notification)) {
            return ['status' => 'invalid_signature'];
        }

        $orderId = (string) ($notification['order_id'] ?? $notification['merchant_order_id'] ?? '');
        $transactionId = (string) ($notification['transaction_id'] ?? '');
        if ($transactionId === '' && $orderId === '') {
            return ['status' => 'invalid_payload'];
        }

        $this->configureMidtrans(false);

        try {
            $transactionResponse = Transaction::status($transactionId !== '' ? $transactionId : $orderId);
        } catch (Exception $e) {
            Log::warning('Midtrans status lookup failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            // Gagal memanggil Midtrans -> jangan update order
            return ['status' => 'pending'];
        }

        $transactionStatus = strtolower(trim((string) ($transactionResponse->transaction_status ?? '')));
        $resolvedOrderCode = $orderId !== '' ? $orderId : (string) ($transactionResponse->order_id ?? '');
        $resolvedTxId = $transactionId !== '' ? $transactionId : (string) ($transactionResponse->transaction_id ?? '');

        if (in_array($transactionStatus, ['expire', 'cancel', 'deny'], true)) {
            $order = ($resolvedOrderCode !== '' ? Order::where('order_code', $resolvedOrderCode)->first() : null)
                ?? ($resolvedTxId !== '' ? Order::where('midtrans_transaction_id', $resolvedTxId)->first() : null);

            if ($order && $order->payment_status !== 'paid' && $order->status === 'diproses') {
                $this->orderService->cancelOrder($order);
            }

            return ['status' => 'cancelled'];
        }

        if ((int) ($transactionResponse->status_code ?? 0) !== 200) {
            return ['status' => 'pending'];
        }

        $fraudStatus = strtolower(trim((string) ($transactionResponse->fraud_status ?? '')));
        if ($fraudStatus !== '' && $fraudStatus !== 'accept') {
            return ['status' => 'fraud_rejected'];
        }

        if (! in_array($transactionStatus, ['settlement', 'capture', 'paid'], true)) {
            return ['status' => 'pending'];
        }

        $order = ($resolvedOrderCode !== '' ? Order::where('order_code', $resolvedOrderCode)->first() : null)
            ?? ($resolvedTxId !== '' ? Order::where('midtrans_transaction_id', $resolvedTxId)->first() : null);

        if (! $order) {
            return ['status' => 'order_not_found'];
        }

        if ($order->payment_status !== 'paid') {
            if ($resolvedTxId !== '') {
                $order->midtrans_transaction_id = $resolvedTxId;
                $order->save();
            }

            $this->orderService->confirmPayment($order);
        }

        return ['status' => 'paid'];
    }
}
