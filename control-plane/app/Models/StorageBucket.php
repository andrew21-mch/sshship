<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorageBucket extends Model
{
    protected $fillable = ['storage_service_id', 'name'];

    public function storageService(): BelongsTo
    {
        return $this->belongsTo(StorageService::class);
    }
}
