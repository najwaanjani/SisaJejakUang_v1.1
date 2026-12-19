<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class SaveTransactionRequest extends FormRequest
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
        $buktiRule = $this->file('bukti_pengeluaran') instanceof UploadedFile
            ? ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120']
            : ['nullable', 'string'];

        return [
            'buku_tabungan_id' => ['required', 'integer', 'exists:tb_buku_tabungan,id'],
            'kategori_id' => ['required', 'integer', 'exists:tb_kategori,id'],
            'anggaran_id' => ['nullable', 'integer', 'exists:tb_anggaran,id'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'keterangan' => ['required', 'string', 'max:255'],
            'prioritas' => ['nullable', 'string', 'in:Kebutuhan,Keinginan'],
            'tanggal_transaksi' => ['required', 'date_format:Y-m-d'],
            'bukti_pengeluaran' => $buktiRule,
            'hapus_bukti' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'buku_tabungan_id.required' => 'Buku tabungan wajib dipilih.',
            'kategori_id.required' => 'Kategori wajib dipilih.',
            'nominal.required' => 'Nominal transaksi wajib diisi.',
            'nominal.gt' => 'Nominal transaksi harus lebih dari 0.',
            'tanggal_transaksi.required' => 'Tanggal transaksi wajib diisi.',
            'tanggal_transaksi.date_format' => 'Format tanggal transaksi harus YYYY-MM-DD.',
        ];
    }
}
