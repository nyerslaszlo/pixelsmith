<?php

namespace App\Events;

use App\Models\Generation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GenerationUpdatedEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Generation $generation) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('generations.'.$this->generation->uuid),
            new PrivateChannel('users.'.$this->generation->user_id.'.generations'),
            new PrivateChannel('admin.generations'),
        ];
    }

    /** @return array{uuid: string} */
    public function broadcastWith(): array
    {
        return ['uuid' => $this->generation->uuid];
    }
}
