<?php
namespace App\Notifications;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use App\Models\Order;
class NewOrderNotification extends Notification {
    use Queueable;
    protected $order;
    public function __construct(Order $order) { $this->order = $order; }
    public function via(object $notifiable): array { return ['database']; }
    public function toArray(object $notifiable): array {
        return [
            'type' => 'new_order',
            'title' => 'New Order Received',
            'message' => "You have a new order #{$this->order->order_number} from {$this->order->customer_name}.",
            'order_id' => $this->order->id,
            'amount' => $this->order->total_amount,
            'url' => route('orders.index'),
        ];
    }
}
