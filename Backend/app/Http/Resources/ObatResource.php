<?php

namespace App\Http\Resources;

use App\Services\SecureImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ObatResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $stokTotal = array_key_exists('stok_total_agg', $this->resource->getAttributes())
            ? (int) $this->stok_total_agg
            : (int) ($this->stok_total ?? 0);

        $expiringSoonStock = array_key_exists('expiring_soon_stock_agg', $this->resource->getAttributes())
            ? (int) $this->expiring_soon_stock_agg
            : 0;

        $expiredStock = array_key_exists('expired_stock_agg', $this->resource->getAttributes())
            ? (int) $this->expired_stock_agg
            : 0;

        $nearestExpiredDate = array_key_exists('nearest_expired_date_agg', $this->resource->getAttributes())
            ? $this->nearest_expired_date_agg
            : null;

        return [
            'id' => $this->id,
            'kategori' => $this->kategori
                ? ['id' => $this->kategori->id, 'nama' => $this->kategori->nama]
                : null,
            'nama' => $this->nama,
            'deskripsi' => $this->deskripsi,
            'harga' => $this->harga,
            'jenis' => $this->jenis,
            'stok_minimum' => $this->stok_minimum,
            'foto' => SecureImageUploadService::toPublicUrl($this->foto, $request),
            'is_active' => (bool) $this->is_active,
            'stok_total' => $stokTotal,
            'expiring_soon_stock' => $expiringSoonStock,
            'expired_stock' => $expiredStock,
            'nearest_expired_date' => $nearestExpiredDate,
            'has_expiring_soon' => $expiringSoonStock > 0,
            'has_expired_stock' => $expiredStock > 0,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
