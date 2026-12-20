<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateResepRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'obat_id' => ['required', 'integer', 'exists:obats,id'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'foto_resep' => [
                'required',
                'file',
                'image',
                'extensions:jpg,jpeg,png',
                'mimes:jpg,jpeg,png',
                'mimetypes:image/jpeg,image/png',
                'max:2048',
            ],
        ];
    }

    public function messages()
    {
        return [
            'obat_id.required' => 'Obat keras yang terkait dengan resep wajib dipilih.',
            'obat_id.integer' => 'ID obat tidak valid.',
            'obat_id.exists' => 'Obat yang dipilih tidak ditemukan.',
            'order_id.exists' => 'Order tidak ditemukan',
            'foto_resep.required' => 'Foto resep wajib diunggah.',
            'foto_resep.file' => 'Foto resep harus berupa file gambar yang valid.',
            'foto_resep.image' => 'File resep harus berupa gambar.',
            'foto_resep.extensions' => 'Format foto resep hanya boleh JPG, JPEG, atau PNG.',
            'foto_resep.mimes' => 'Format foto resep hanya boleh JPG, JPEG, atau PNG.',
            'foto_resep.mimetypes' => 'Format foto resep hanya boleh JPG, JPEG, atau PNG.',
            'foto_resep.max' => 'Ukuran foto resep maksimal 2 MB.',
        ];
    }
}
