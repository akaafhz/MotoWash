<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id',
        'device_name',
        'location',
        'mqtt_topic',
        'status',
        'is_active',
        'last_seen_at',
        'firmware_version',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    public function rules(): HasMany
    {
        return $this->hasMany(ScanRule::class, 'device_id', 'device_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ScanLog::class, 'device_id', 'device_id');
    }
}
