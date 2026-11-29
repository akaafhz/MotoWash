<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'device_id',
        'booking_id',
        'qr_token',
        'scanned_at',
        'from_status',
        'to_status',
        'is_valid',
        'rejection_reason',
        'raw_payload',
    ];

    protected $casts = [
        'scanned_at' => 'datetime',
        'is_valid' => 'boolean',
        'raw_payload' => 'array',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
