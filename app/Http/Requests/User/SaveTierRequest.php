<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class SaveTierRequest extends FormRequest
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
            'nama_tingkat' => ['required', 'string', 'max:60'],
            'urutan' => ['required', 'integer', 'min:1'],
            'batas_porsi' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_tingkat.required' => 'Nama tingkat anggaran wajib diisi.',
            'urutan.required' => 'Urutan prioritas wajib diisi.',
            'urutan.min' => 'Urutan prioritas minimal 1.',
        ];
    }
}
