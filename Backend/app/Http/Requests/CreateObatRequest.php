<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateObatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_active') && !is_bool($this->input('is_active'))) {
            $raw = $this->input('is_active');
            $parsed = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $this->merge(['is_active' => $parsed]);
            }
        }

        if ($this->has('foto') && !$this->hasFile('foto')) {
            $val = $this->input('foto');
            if ($val === '' || $val === null) {
                $this->merge(['foto' => null]);
            }
        }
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
            'foto' => [
                'nullable',
                'file',
                'image',
                'extensions:jpg,jpeg,png',
                'mimes:jpg,jpeg,png',
                'mimetypes:image/jpeg,image/png',
                'max:2048',
            ],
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
            'foto.file' => 'Foto obat harus berupa file gambar yang valid.',
            'foto.image' => 'File yang diunggah harus berupa gambar.',
            'foto.extensions' => 'Format gambar obat hanya boleh JPG, JPEG, atau PNG.',
            'foto.mimes' => 'Format gambar obat hanya boleh JPG, JPEG, atau PNG.',
            'foto.mimetypes' => 'Format gambar obat hanya boleh JPG, JPEG, atau PNG.',
            'foto.max' => 'Ukuran gambar obat maksimal 2 MB.',
        ];
    }
}
