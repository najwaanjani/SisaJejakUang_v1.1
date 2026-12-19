<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TingkatAnggaran extends Model
{
    protected $table = 'tb_tingkat_anggaran';

    protected $fillable = [
        'user_id',
        'nama_tingkat',
        'urutan',
        'batas_porsi',
        'is_default',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'batas_porsi' => 'decimal:2',
        'is_default' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function anggaran(): HasMany
    {
        return $this->hasMany(Anggaran::class, 'tingkat_id');
    }
}
