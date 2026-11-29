<?php

namespace App\Events;

use App\Models\Booking;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class QueueStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Booking $booking,
        public ?string $previousStatus = null,
        public ?string $deviceId = null
    ) {}

    public function broadcastOn(): array
    {
        $channels = [
            new Channel('queue-live'),
        ];

        if ($this->booking->user_id) {
            $channels[] = new PrivateChannel('customer.'.$this->booking->user_id);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'QueueStatusUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'booking' => $this->booking->load('user'),
            'previous_status' => $this->previousStatus,
            'device_id' => $this->deviceId,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
