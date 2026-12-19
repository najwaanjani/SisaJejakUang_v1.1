<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodeAnggaran extends Model
{
    protected $table = 'tb_periode_anggaran';
    public const UPDATED_AT = null;

    protected $fillable = [
        'anggaran_id',
        'periode',
        'limit_dasar',
        'bawa_sisa',
        'limit_efektif',
    ];

    protected $casts = [
        'limit_dasar' => 'decimal:2',
        'bawa_sisa' => 'decimal:2',
        'limit_efektif' => 'decimal:2',
    ];

    public function anggaran(): BelongsTo
    {
        return $this->belongsTo(Anggaran::class, 'anggaran_id');
    }
}
