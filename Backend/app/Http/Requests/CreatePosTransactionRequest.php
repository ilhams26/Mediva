<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePosTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'staf';
    }

    public function rules(): array
    {
        $isQris = $this->input('metode_pembayaran') === 'qris';

        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.obat_id' => ['required', 'integer', 'exists:obats,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'metode_pembayaran' => ['required', Rule::in(['cash', 'qris'])],
            'uang_diterima' => [
                Rule::requiredIf($this->input('metode_pembayaran') === 'cash'),
                'nullable',
                'numeric',
                'min:0',
            ],
            'payment_confirmed' => $isQris
                ? ['required', 'accepted']
                : ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang POS wajib memiliki minimal 1 obat.',
            'items.*.obat_id.exists' => 'Obat yang dipilih tidak ditemukan.',
            'items.*.qty.min' => 'Jumlah minimal 1 unit.',
            'metode_pembayaran.in' => 'Metode pembayaran POS hanya mendukung tunai (cash) atau QRIS manual (qris).',
            'uang_diterima.required' => 'Nominal uang diterima wajib diisi untuk pembayaran tunai.',
            'payment_confirmed.required' => 'Konfirmasi penerimaan dana QRIS oleh staf wajib dilakukan.',
            'payment_confirmed.accepted' => 'Pembayaran QRIS belum dikonfirmasi diterima oleh staf.',
        ];
    }
}
