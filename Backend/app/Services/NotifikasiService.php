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
        return Notifikasi::with('obat')
            ->where('user_id', $userId)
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
        $notifikasi = Notifikasi::with('obat')->findOrFail($notificationId);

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
        ?int $referenceId = null,
        ?int $obatId = null
    ): ?Notifikasi {
        try {
            return Notifikasi::create([
                'user_id'      => $userId,
                'title'        => $title,
                'message'      => $message,
                'tipe'         => $tipe,
                'reference_id' => $referenceId,
                'obat_id'      => $obatId,
                'is_read'      => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi: ' . $e->getMessage(), [
                'user_id'      => $userId,
                'tipe'         => $tipe,
                'reference_id' => $referenceId,
                'obat_id'      => $obatId,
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

        $obatId = $resep->obat_id ? (int) $resep->obat_id : null;
        $namaObat = $resep->obat?->nama;

        if ($resep->status === 'disetujui') {
            $message = $namaObat
                ? "Resep untuk {$namaObat} telah disetujui oleh staf Mediva. Silakan buka keranjang untuk melanjutkan checkout."
                : 'Resep untuk obat yang Anda pilih telah disetujui oleh staf Mediva. Silakan buka keranjang untuk melanjutkan checkout.';

            return $this->createNotification(
                (int) $resep->user_id,
                'Resep Anda Telah Disetujui',
                $message,
                'resep_disetujui',
                (int) $resep->id,
                $obatId
            );
        }

        $rejectMessage = $namaObat
            ? "Resep untuk {$namaObat} ditolak oleh staf Mediva. Silakan unggah ulang resep yang valid atau hubungi apotek."
            : "Resep #{$resep->id} Anda ditolak oleh staf. Silakan unggah ulang resep yang valid atau hubungi apotek.";

        return $this->createNotification(
            (int) $resep->user_id,
            'Resep Ditolak',
            $rejectMessage,
            'resep_ditolak',
            (int) $resep->id,
            $obatId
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
