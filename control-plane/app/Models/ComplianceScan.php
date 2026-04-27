<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplianceScan extends Model
{
    protected $table = 'compliance_scans';

    protected $fillable = [
        'user_id',
        'team_id',
        'project_id',
        'server_id',
        'status',
        'message',
        'packages_total',
        'packages_unknown_license',
        'packages_flagged',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ComplianceScanItem::class, 'scan_id');
    }

    public function violations(): HasMany
    {
        return $this->hasMany(ComplianceScanPolicyViolation::class, 'scan_id');
    }
}

