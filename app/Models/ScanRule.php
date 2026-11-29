<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id',
        'from_status',
        'to_status',
        'is_active',
        'description',
        'success_message',
        'failure_message',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }
}
