<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'obat_id' => ['required', 'integer', 'exists:obats,id'],
            'batch_number' => ['required', 'string', 'max:255'],
            'expired_date' => ['required', 'date'],
            'jumlah_awal' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'obat_id.required' => 'Obat wajib dipilih.',
            'obat_id.exists' => 'Obat tidak ditemukan.',
            'batch_number.required' => 'Nomor batch wajib diisi.',
            'expired_date.required' => 'Tanggal kedaluwarsa wajib diisi.',
            'jumlah_awal.required' => 'Jumlah awal wajib diisi.',
            'jumlah_awal.integer' => 'Jumlah awal harus berupa bilangan bulat.',
            'jumlah_awal.min' => 'Jumlah awal minimal 1.',
            'jumlah_awal.max' => 'Jumlah awal maksimal 1.000.000.',
        ];
    }
}
