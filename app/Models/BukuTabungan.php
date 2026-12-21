<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BukuTabungan extends Model
{
    protected $table = 'tb_buku_tabungan';

    protected $fillable = [
        'user_id',
        'nama_buku',
        'saldo_awal',
        'saldo_saat_ini',
    ];

    protected $casts = [
        'saldo_awal' => 'decimal:2',
        'saldo_saat_ini' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function anggaran(): HasMany
    {
        return $this->hasMany(Anggaran::class, 'buku_tabungan_id');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'buku_tabungan_id');
    }

    public function pemasukan(): HasMany
    {
        return $this->hasMany(Pemasukan::class, 'buku_tabungan_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(BukuTabunganMember::class, 'buku_tabungan_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(BukuTabunganInvitation::class, 'buku_tabungan_id');
    }
}
