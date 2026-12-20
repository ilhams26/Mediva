<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $source = $this->input('order_source', 'mobile');
        $allowedMethods = $source === 'pos' ? ['cash', 'qris'] : ['cash', 'midtrans'];
        $isPosQris = $source === 'pos' && $this->input('metode_pembayaran') === 'qris';

        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.obat_id' => ['required', 'integer', 'exists:obats,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'metode_pembayaran' => ['required', Rule::in($allowedMethods)],
            'resep_id' => ['nullable', 'integer', 'exists:resep,id'],
            'resep_ids' => ['nullable', 'array'],
            'resep_ids.*' => ['integer', 'exists:resep,id'],
            'order_source' => ['nullable', 'in:mobile,pos'],
            'uang_diterima' => ['nullable', 'numeric', 'min:0'],
            'payment_confirmed' => $isPosQris
                ? ['required', 'accepted']
                : ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Order harus memiliki minimal 1 item.',
            'items.*.obat_id.exists' => 'Obat tidak ditemukan.',
            'items.*.qty.min' => 'Quantity minimal 1.',
            'metode_pembayaran.in' => 'Metode pembayaran tidak sesuai dengan jalur transaksi (mobile: cash/midtrans, pos: cash/qris).',
            'order_source.in' => 'Order source tidak valid (mobile|pos).',
            'payment_confirmed.required' => 'Pembayaran QRIS POS wajib dikonfirmasi oleh staf.',
            'payment_confirmed.accepted' => 'Pembayaran QRIS POS belum dikonfirmasi diterima oleh staf.',
        ];
    }
}
