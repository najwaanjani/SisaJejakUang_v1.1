<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class StoreBatchIncomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $entries = $this->input('entries', []);
        if (is_array($entries)) {
            $normalized = [];
            foreach ($entries as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rawNom = $row['nominal'] ?? null;
                $normalized[] = [
                    'buku_tabungan_id' => $row['buku_tabungan_id'] ?? null,
                    'nominal' => ($rawNom === '' || $rawNom === null) ? 0 : $rawNom,
                ];
            }
            $this->merge(['entries' => $normalized]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.buku_tabungan_id' => ['required', 'integer', 'exists:tb_buku_tabungan,id'],
            'entries.*.nominal' => ['nullable', 'numeric', 'min:0'],
            'tanggal_pemasukan' => ['nullable', 'date_format:Y-m-d'],
            'mode_input' => ['nullable', 'in:manual,otomatis'],
            'jadwal_otomatis' => ['nullable', 'in:sekali,bulanan'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'entries.required' => 'Daftar buku tabungan tidak boleh kosong.',
            'entries.*.nominal.min' => 'Nominal pemasukan tidak boleh negatif.',
            'tanggal_pemasukan.date_format' => 'Format tanggal pemasukan harus YYYY-MM-DD.',
        ];
    }
}
