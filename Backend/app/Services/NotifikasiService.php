<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\Order;
use App\Models\Resep;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class NotifikasiService
{
    /**
     * Ambil daftar notifikasi milik pengguna tertentu, urut terbaru.
     */
    public function getUserNotifications(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return Notifikasi::where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * Hitung jumlah notifikasi yang belum dibaca milik pengguna.
     */
    public function getUnreadCount(int $userId): int
    {
        return Notifikasi::where('user_id', $userId)
            ->where('is_read', false)
            ->count();
    }

    /**
     * Tandai notifikasi sebagai dibaca dengan verifikasi kepemilikan.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws AuthorizationException
     */
    public function markAsRead(int $notificationId, int $userId): Notifikasi
    {
        $notifikasi = Notifikasi::findOrFail($notificationId);

        if ((int) $notifikasi->user_id !== $userId) {
            throw new AuthorizationException('Anda tidak memiliki akses ke notifikasi ini.');
        }

        if (!$notifikasi->is_read) {
            $notifikasi->is_read = true;
            $notifikasi->save();
        }

        return $notifikasi;
    }

    /**
     * Buat notifikasi secara non-blocking agar kegagalan notifikasi tidak menggagalkan transaksi utama.
     */
    public function createNotification(
        int $userId,
        string $title,
        string $message,
        string $tipe,
        ?int $referenceId = null
    ): ?Notifikasi {
        try {
            return Notifikasi::create([
                'user_id'      => $userId,
                'title'        => $title,
                'message'      => $message,
                'tipe'         => $tipe,
                'reference_id' => $referenceId,
                'is_read'      => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi: ' . $e->getMessage(), [
                'user_id'      => $userId,
                'tipe'         => $tipe,
                'reference_id' => $referenceId,
            ]);

            return null;
        }
    }

    /**
     * Kirim notifikasi ke pemilik resep ketika resep divalidasi (disetujui/ditolak).
     */
    public function notifyResepValidated(Resep $resep): ?Notifikasi
    {
        if (!$resep->user_id || !in_array($resep->status, ['disetujui', 'ditolak'], true)) {
            return null;
        }

        if ($resep->status === 'disetujui') {
            return $this->createNotification(
                (int) $resep->user_id,
                'Resep Disetujui',
                "Resep #{$resep->id} Anda telah disetujui oleh staf. Anda dapat melanjutkan pesanan obat keras.",
                'resep_disetujui',
                (int) $resep->id
            );
        }

        return $this->createNotification(
            (int) $resep->user_id,
            'Resep Ditolak',
            "Resep #{$resep->id} Anda ditolak oleh staf. Silakan unggah ulang resep yang valid atau hubungi apotek.",
            'resep_ditolak',
            (int) $resep->id
        );
    }

    /**
     * Kirim notifikasi perubahan status khusus untuk Mobile Order yang memiliki user_id.
     */
    public function notifyOrderStatusChanged(Order $order): ?Notifikasi
    {
        if ($order->order_source !== 'mobile' || empty($order->user_id)) {
            return null;
        }

        $templates = [
            'siap_diambil' => [
                'title'   => 'Pesanan Siap Diambil',
                'message' => "Pesanan {$order->order_code} sudah siap diambil di apotek.",
                'tipe'    => 'order_siap_diambil',
            ],
            'selesai' => [
                'title'   => 'Pesanan Selesai',
                'message' => "Pesanan {$order->order_code} telah selesai. Terima kasih telah berbelanja di Mediva.",
                'tipe'    => 'order_selesai',
            ],
            'dibatalkan' => [
                'title'   => 'Pesanan Dibatalkan',
                'message' => "Pesanan {$order->order_code} telah dibatalkan.",
                'tipe'    => 'order_dibatalkan',
            ],
        ];

        $template = $templates[$order->status] ?? null;
        if (!$template) {
            return null;
        }

        return $this->createNotification(
            (int) $order->user_id,
            $template['title'],
            $template['message'],
            $template['tipe'],
            (int) $order->id
        );
    }
}
