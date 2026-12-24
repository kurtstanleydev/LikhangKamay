<?php
namespace App\Events;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
class TeamMessageSeen implements ShouldBroadcastNow {
    use Dispatchable, InteractsWithSockets, SerializesModels;
    public $receiverId;
    public $senderId;
    public function __construct($receiverId, $senderId) {
        $this->receiverId = $receiverId;
        $this->senderId = $senderId;
    }
    public function broadcastOn(): array { return [new PrivateChannel('team-chat.' . $this->receiverId)]; }
    public function broadcastAs(): string { return 'team.message.seen'; }
    public function broadcastWith(): array { return ['receiverId' => $this->receiverId, 'senderId' => $this->senderId, 'receiver_id' => $this->receiverId, 'sender_id' => $this->senderId]; }
}
