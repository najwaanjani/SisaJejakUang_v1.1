<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaksi extends Model
{
    protected $table = 'tb_transaksi';

    protected $fillable = [
        'user_id',
        'buku_tabungan_id',
        'anggaran_id',
        'kategori_id',
        'tanggal_transaksi',
        'keterangan',
        'nominal',
        'prioritas',
        'bukti_pengeluaran',
    ];

    protected $casts = [
        'tanggal_transaksi' => 'date:Y-m-d',
        'nominal' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function bukuTabungan(): BelongsTo
    {
        return $this->belongsTo(BukuTabungan::class, 'buku_tabungan_id');
    }

    public function anggaran(): BelongsTo
    {
        return $this->belongsTo(Anggaran::class, 'anggaran_id');
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'kategori_id');
    }
}
