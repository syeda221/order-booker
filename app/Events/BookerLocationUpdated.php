<?php

namespace App\Events;

use App\Models\BookerLocationLog;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcasts validated live GPS updates to the distributor's private Reverb/Pusher channel.
 * Channel: private-distributor.{distributor_id}
 */
class BookerLocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $payload;
    public int $distributorId;

    public function __construct(BookerLocationLog $log)
    {
        $this->distributorId = (int) $log->distributor_id;
        $this->payload = [
            'booker_user_id' => (int) $log->booker_user_id,
            'latitude' => (float) $log->latitude,
            'longitude' => (float) $log->longitude,
            'accuracy' => $log->accuracy,
            'speed' => $log->speed,
            'heading' => $log->heading,
            'battery' => $log->battery,
            'is_charging' => (bool) $log->is_charging,
            'is_mock' => (bool) $log->is_mock,
            'recorded_at' => optional($log->recorded_at)->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('distributor.' . $this->distributorId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'booker.location.updated';
    }
}
