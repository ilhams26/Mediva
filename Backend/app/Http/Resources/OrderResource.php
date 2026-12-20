<?php

namespace App\Http\Resources;

use App\Services\SecureImageUploadService;
use App\Services\StockReservationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $expiresAt = $this->reservation?->expires_at;
        if (
            ! $expiresAt &&
            ($this->order_source ?? 'mobile') === 'mobile' &&
            $this->payment_status === 'unpaid' &&
            $this->status === 'diproses' &&
            $this->created_at
        ) {
            $duration = $this->metode_pembayaran === 'midtrans'
                ? StockReservationService::DURASI_MIDTRANS_DETIK
                : StockReservationService::DURASI_TUNAI_DETIK;
            $expiresAt = $this->created_at->copy()->addSeconds($duration);
        }

        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'order_source' => $this->order_source ?? 'mobile',
            'created_by' => $this->created_by,
            'created_by_user' => $this->createdBy
                ? [
                    'id' => $this->createdBy->id,
                    'username' => $this->createdBy->username,
                ]
                : null,
            'user' => $this->user
                ? [
                    'id' => $this->user->id,
                    'username' => $this->user->username,
                    'no_hp' => $this->user->no_hp,
                ]
                : null,
            'items' => $this->items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'obat' => [
                        'id' => $item->obat?->id,
                        'nama' => $item->obat?->nama ?? 'Obat',
                        'jenis' => $item->obat?->jenis ?? 'biasa',
                    ],
                    'qty' => $item->qty,
                    'harga' => $item->harga,
                    'subtotal' => $item->subtotal,
                ];
            }),
            'total_harga' => $this->total_harga,
            'metode_pembayaran' => $this->metode_pembayaran,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'resep' => $this->resep?->id,
            'resep_detail' => $this->resep
                ? [
                    'id' => $this->resep->id,
                    'status' => $this->resep->status,
                    'foto_resep' => $this->resep->foto_resep
                        ? SecureImageUploadService::toProtectedResepPhotoUrl((int) $this->resep->id, $request)
                        : null,
                    'validated_at' => $this->resep->validated_at?->toIso8601String(),
                ]
                : null,
            'snap_token' => $this->snap_token,
            'midtrans_transaction_id' => $this->midtrans_transaction_id,
            'expires_at' => $expiresAt?->toISOString(),
            'reservation_status' => $this->reservation?->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
