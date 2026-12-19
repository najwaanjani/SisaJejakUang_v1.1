<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Anggaran extends Model
{
    protected $table = 'tb_anggaran';

    protected $fillable = [
        'buku_tabungan_id',
        'nama_anggaran',
        'batas_limit',
        'tingkat_id',
    ];

    protected $casts = [
        'batas_limit' => 'decimal:2',
    ];

    public function bukuTabungan(): BelongsTo
    {
        return $this->belongsTo(BukuTabungan::class, 'buku_tabungan_id');
    }

    public function tingkat(): BelongsTo
    {
        return $this->belongsTo(TingkatAnggaran::class, 'tingkat_id');
    }

    public function periode(): HasMany
    {
        return $this->hasMany(PeriodeAnggaran::class, 'anggaran_id');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'anggaran_id');
    }
}
