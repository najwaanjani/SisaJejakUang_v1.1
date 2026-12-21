<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BukuTabunganInvitation extends Model
{
    protected $table = 'tb_buku_tabungan_invitations';

    protected $fillable = [
        'buku_tabungan_id',
        'inviter_id',
        'invitee_email',
        'role',
        'token',
        'status',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function bukuTabungan(): BelongsTo
    {
        return $this->belongsTo(BukuTabungan::class, 'buku_tabungan_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }
}
