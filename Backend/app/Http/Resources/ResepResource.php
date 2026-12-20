<?php

namespace App\Http\Resources;

use App\Services\SecureImageUploadService;
use Illuminate\Http\Resources\Json\JsonResource;

class ResepResource extends JsonResource
{
    public function toArray($request)
    {
        $isUsed = $this->order_id !== null && ($this->order?->status !== 'dibatalkan');

        return [
            'id' => $this->id,
            'obat_id' => $this->obat_id ? (int) $this->obat_id : null,
            'obat' => $this->obat ? [
                'id' => $this->obat->id,
                'nama' => $this->obat->nama,
                'jenis' => $this->obat->jenis,
            ] : null,
            'user' => $this->user ? [
                'id' => $this->user->id,
                'username' => $this->user->username,
                'no_hp' => $this->user->no_hp,
                'nama' => $this->user->username,
            ] : null,
            'order_id' => $this->order_id ? (int) $this->order_id : null,
            'order' => $this->order ? [
                'id' => $this->order->id,
                'order_code' => $this->order->order_code,
                'total_harga' => (float) ($this->order->total_harga ?? 0),
                'status' => $this->order->status,
                'payment_status' => $this->order->payment_status,
            ] : null,
            'is_used' => $isUsed,
            'foto_resep' => $this->foto_resep
                ? SecureImageUploadService::toProtectedResepPhotoUrl((int) $this->id, $request)
                : null,
            'status' => $this->status,
            'validator' => $this->validator ? [
                'id' => $this->validator->id,
                'username' => $this->validator->username,
                'nama' => $this->validator->username,
            ] : null,
            'validated_at' => $this->validated_at ? $this->validated_at->format('Y-m-d H:i:s') : null,
            'created_at' => $this->created_at ? $this->created_at->format('Y-m-d H:i:s') : null,
            'updated_at' => $this->updated_at ? $this->updated_at->format('Y-m-d H:i:s') : null,
        ];
    }
}
