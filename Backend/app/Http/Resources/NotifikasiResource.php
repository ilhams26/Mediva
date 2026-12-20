<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotifikasiResource extends JsonResource
{
    /**
     * Transformasi model Notifikasi ke payload JSON API.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isResepType = in_array($this->tipe, ['resep_disetujui', 'resep_ditolak'], true);

        return [
            'id'           => $this->id,
            'title'        => $this->title,
            'message'      => $this->message,
            'tipe'         => $this->tipe,
            'reference_id' => $this->reference_id,
            'resep_id'     => $isResepType ? $this->reference_id : null,
            'obat_id'      => $this->obat_id ? (int) $this->obat_id : null,
            'obat_nama'    => $this->obat?->nama,
            'is_read'      => (bool) $this->is_read,
            'created_at'   => $this->created_at?->toIso8601String(),
            'updated_at'   => $this->updated_at?->toIso8601String(),
        ];
    }
}
