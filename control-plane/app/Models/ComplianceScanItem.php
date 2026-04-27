<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplianceScanItem extends Model
{
    protected $table = 'compliance_scan_items';

    protected $fillable = [
        'scan_id',
        'ecosystem',
        'name',
        'version',
        'license',
        'license_source',
        'homepage',
        'repository',
        'path',
        'is_flagged',
        'flag_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_flagged' => 'boolean',
        ];
    }

    public function scan(): BelongsTo
    {
        return $this->belongsTo(ComplianceScan::class, 'scan_id');
    }
}

