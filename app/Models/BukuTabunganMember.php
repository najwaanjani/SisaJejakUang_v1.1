<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BukuTabunganMember extends Model
{
    protected $table = 'tb_buku_tabungan_members';

    public $timestamps = false;

    protected $fillable = [
        'buku_tabungan_id',
        'user_id',
        'role',
        'joined_at',
    ];

    public function bukuTabungan(): BelongsTo
    {
        return $this->belongsTo(BukuTabungan::class, 'buku_tabungan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
