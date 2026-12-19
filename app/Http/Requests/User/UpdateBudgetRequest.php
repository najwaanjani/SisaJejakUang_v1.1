<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBudgetRequest extends FormRequest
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
            'nama_anggaran' => ['required', 'string', 'max:100'],
            'batas_limit' => ['required', 'numeric', 'gt:0'],
            'tingkat_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_anggaran.required' => 'Nama anggaran wajib diisi.',
            'batas_limit.required' => 'Batas limit anggaran wajib diisi.',
            'batas_limit.gt' => 'Batas limit anggaran harus lebih dari 0.',
        ];
    }
}
