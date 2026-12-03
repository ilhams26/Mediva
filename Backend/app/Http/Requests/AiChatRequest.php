<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AiChatRequest extends FormRequest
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
            'message'           => ['required', 'string', 'max:1000'],
            'history'           => ['nullable', 'array', 'max:20'],
            'history.*.role'    => ['required_with:history', 'string', 'in:user,assistant,model'],
            'history.*.content' => ['required_with:history', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required'            => 'Pertanyaan wajib diisi.',
            'message.string'              => 'Pertanyaan harus berupa teks.',
            'message.max'                 => 'Pertanyaan maksimal 1000 karakter.',
            'history.array'               => 'Riwayat percakapan harus berupa array.',
            'history.max'                 => 'Riwayat percakapan maksimal 20 pesan.',
            'history.*.role.required_with' => 'Role pada riwayat percakapan wajib diisi.',
            'history.*.role.in'           => 'Role riwayat percakapan harus user, assistant, atau model.',
            'history.*.content.required_with' => 'Isi pesan pada riwayat percakapan wajib diisi.',
            'history.*.content.max'       => 'Isi pesan riwayat maksimal 1000 karakter.',
        ];
    }
}
