<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateObatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kategori_id' => ['nullable', 'integer', 'exists:kategoris,id'],
            'nama' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'harga' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'jenis' => ['nullable', 'in:biasa,keras'],
            'stok_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'foto' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'kategori_id.exists' => 'Kategori tidak ditemukan.',
            'nama.max' => 'Nama obat maksimal 255 karakter.',
            'harga.integer' => 'Harga harus berupa bilangan bulat tanpa koma/desimal.',
            'harga.min' => 'Harga minimal Rp 1.',
            'harga.max' => 'Harga maksimal Rp 99.999.999.',
            'stok_minimum.integer' => 'Stok minimum harus berupa bilangan bulat.',
            'stok_minimum.min' => 'Stok minimum tidak boleh negatif.',
            'stok_minimum.max' => 'Stok minimum maksimal 1.000.000.',
            'jenis.in' => 'Jenis harus biasa atau keras.',
        ];
    }
}
