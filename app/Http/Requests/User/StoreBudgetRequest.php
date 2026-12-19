<?php

namespace App\Http\Requests\User;

class StoreBudgetRequest extends UpdateBudgetRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'buku_tabungan_id' => ['required', 'integer', 'exists:tb_buku_tabungan,id'],
        ]);
    }
}
