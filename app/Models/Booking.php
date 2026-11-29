<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'vehicle_type',
        'queue_number',
        'qr_token',
        'qr_token_hash',
        'qr_token_expires_at',
        'bike_model',
        'plat_nomor',
        'scheduled_time',
        'location',
        'service_type',
        'notes',
        'status',
        'skip_reason',
        'washer_name',
        'payment_method',
        'payment_status',
        'payment_amount',
        'payment_proof',
        'payment_rejection_reason',
        'barcode_active',
        'paid_at',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'barcode_active' => 'boolean',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'qr_token_expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public static function generateUniqueToken(): array
    {
        do {
            $token = 'MW1:'.strtoupper(Str::random(24));
            $hash = hash('sha256', $token);
        } while (static::where('qr_token_hash', $hash)->exists());

        return [
            'token' => $token,
            'hash' => $hash,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getServicePriceAttribute(): int
    {
        $prices = [
            'motor' => [
                'Cuci Biasa' => 15000,
                'Steam' => 25000,
                'Detailing' => 50000,
            ],
            'mobil' => [
                'Cuci Biasa' => 40000,
                'Steam' => 60000,
                'Detailing' => 120000,
            ],
        ];

        $vType = strtolower($this->vehicle_type ?? 'motor');
        $sName = $this->service_type ?? 'Cuci Biasa';

        return $prices[$vType][$sName] ?? 15000;
    }
}
