<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemLog extends Model
{
    protected $table = 'tb_system_logs';
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor',
        'action',
        'status',
    ];
}
