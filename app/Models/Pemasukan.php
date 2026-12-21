<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pemasukan extends Model
{
    protected $table = 'tb_pemasukan';

    protected $fillable = [
        'user_id',
        'buku_tabungan_id',
        'nominal',
        'tanggal_pemasukan',
        'keterangan',
        'mode_input',
        'jadwal_otomatis',
        'parent_schedule_id',
        'periode_auto',
    ];

    protected $casts = [
        'tanggal_pemasukan' => 'date:Y-m-d',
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
}
