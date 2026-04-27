<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplianceScanPolicyViolation extends Model
{
    protected $table = 'compliance_scan_policy_violations';

    protected $fillable = [
        'scan_id',
        'item_id',
        'rule',
        'severity',
        'message',
    ];

    public function scan(): BelongsTo
    {
        return $this->belongsTo(ComplianceScan::class, 'scan_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ComplianceScanItem::class, 'item_id');
    }
}

