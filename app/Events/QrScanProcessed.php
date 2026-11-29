<?php

namespace App\Events;

use App\Models\Booking;
use App\Models\ScanLog;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class QrScanProcessed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ScanLog $scanLog,
        public ?Booking $booking = null
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('iot-scans'),
            new Channel('admin-channel'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'QrScanProcessed';
    }

    public function broadcastWith(): array
    {
        return [
            'scan_log' => $this->scanLog->load(['device', 'booking']),
            'booking' => $this->booking ? $this->booking->load('user') : null,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
