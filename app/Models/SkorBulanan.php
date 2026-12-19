<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SkorBulanan extends Model
{
    protected $table = 'tb_skor_bulanan';
    public const CREATED_AT = 'dibuat_pada';
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'periode',
        'skor',
        'status',
        'keyakinan',
        'rincian',
    ];

    protected $casts = [
        'skor' => 'integer',
        'rincian' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
