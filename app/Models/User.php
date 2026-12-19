<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'tb_user';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_super_admin',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'is_super_admin' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function getRememberTokenName()
    {
        return null;
    }

    public function bukuTabungan(): HasMany
    {
        return $this->hasMany(BukuTabungan::class, 'user_id');
    }

    public function tingkatAnggaran(): HasMany
    {
        return $this->hasMany(TingkatAnggaran::class, 'user_id');
    }

    public function kategoriKustom(): HasMany
    {
        return $this->hasMany(Kategori::class, 'user_id');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'user_id');
    }

    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class, 'user_id');
    }

    public function skorBulanan(): HasMany
    {
        return $this->hasMany(SkorBulanan::class, 'user_id');
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'user_id');
    }
}
