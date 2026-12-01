<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jumlah_sisa' => ['required', 'integer', 'min:0', 'max:1000000'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'jumlah_sisa.required' => 'Jumlah sisa wajib diisi.',
            'jumlah_sisa.integer' => 'Jumlah sisa harus berupa bilangan bulat.',
            'jumlah_sisa.min' => 'Jumlah stok tidak boleh negatif.',
            'jumlah_sisa.max' => 'Jumlah stok maksimal 1.000.000.',
            'keterangan.max' => 'Alasan penyesuaian maksimal 255 karakter.',
        ];
    }
}
