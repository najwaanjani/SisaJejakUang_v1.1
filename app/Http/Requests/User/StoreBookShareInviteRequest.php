<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class StoreBookShareInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:150'],
            'role' => ['required', 'in:editor,viewer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Email penerima undangan wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'role.in' => 'Peran kolaborator harus Editor atau Viewer.',
        ];
    }
}
