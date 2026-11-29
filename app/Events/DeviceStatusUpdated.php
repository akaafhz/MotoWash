<?php

namespace App\Events;

use App\Models\Device;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DeviceStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Device $device
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('iot-devices'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'DeviceStatusUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'device' => $this->device,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
