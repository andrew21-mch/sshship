<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FxRate extends Model
{
    protected $table = 'fx_rates';

    protected $fillable = [
        'base',
        'quote',
        'rate',
        'fetched_at',
    ];

    protected $casts = [
        'rate'       => 'decimal:8',
        'fetched_at' => 'datetime',
    ];
}

