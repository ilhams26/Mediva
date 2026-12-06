<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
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

    public function messages(): array
    {
        return [
            'avatar.required'   => 'Foto profil wajib dipilih.',
            'avatar.file'       => 'Foto profil harus berupa file gambar yang valid.',
            'avatar.image'      => 'File foto profil harus berupa gambar.',
            'avatar.extensions' => 'Format foto profil hanya boleh JPG, JPEG, atau PNG.',
            'avatar.mimes'      => 'Format foto profil hanya boleh JPG, JPEG, atau PNG.',
            'avatar.mimetypes'  => 'Format foto profil hanya boleh JPG, JPEG, atau PNG.',
            'avatar.max'        => 'Ukuran foto profil maksimal 2 MB.',
        ];
    }
}
