<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateObatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kategori_id' => ['required', 'integer', 'exists:kategoris,id'],
            'nama' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'harga' => ['required', 'integer', 'min:1', 'max:99999999'],
            'jenis' => ['nullable', 'in:biasa,keras'],
            'stok_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'foto' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'kategori_id.required' => 'Kategori wajib dipilih.',
            'kategori_id.exists' => 'Kategori tidak ditemukan.',
            'nama.required' => 'Nama obat wajib diisi.',
            'nama.max' => 'Nama obat maksimal 255 karakter.',
            'harga.required' => 'Harga wajib diisi.',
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
