<?php

namespace App\Http\Resources;

use App\Services\SecureImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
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
                    'foto_resep' => SecureImageUploadService::toPublicUrl($this->resep->foto_resep, $request),
                    'validated_at' => $this->resep->validated_at?->toIso8601String(),
                ]
                : null,
            'snap_token' => $this->snap_token,
            'midtrans_transaction_id' => $this->midtrans_transaction_id,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
