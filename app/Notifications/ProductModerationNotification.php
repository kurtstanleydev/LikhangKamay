<?php
namespace App\Notifications;
use App\Models\Product;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
class ProductModerationNotification extends Notification {
    use Queueable;
    public function __construct(protected Product $product, protected string $status, protected ?string $feedback = null) {
    }
    public function via(object $notifiable): array {
        $channels = ['database'];
        if ($this->isNotifiableInactive($notifiable)) { $channels[] = 'mail'; }
        return $channels;
    }
    protected function isNotifiableInactive(object $notifiable): bool {
        if ($notifiable instanceof \App\Models\User) {
            if ($notifiable->isStaff()) { return !$notifiable->isWorkspaceAccessEnabled() || $notifiable->isPlanWorkspaceSuspended(); }
            if ($notifiable->isArtisan()) { return $notifiable->artisan_status !== 'approved'; }
        }
        return false;
    }
    public function toMail(object $notifiable): \App\Mail\ProductModerationResult {
        return (new \App\Mail\ProductModerationResult($this->product, $this->status, $this->feedback))->to($notifiable->email);
    }
    public function toArray(object $notifiable): array {
        $statusKey = match($this->status) {
            'approve', 'approved' => 'approved',
            'reject', 'rejected' => 'rejected',
            'flag', 'flagged' => 'flagged',
            default => $this->status,
        };
        $statusLabel = match($statusKey) {
            'approved' => 'Approved',
            'rejected' => 'Needs Revision',
            'flagged' => 'Flagged',
            default => ucfirst($statusKey),
        };
        $message = match($statusKey) {
            'approved' => "Your product listing for '{$this->product->name}' has been approved and is now active in the marketplace.",
            'rejected' => "Your product listing for '{$this->product->name}' needs revision. Feedback: " . ($this->feedback ?: 'No feedback provided.'),
            'flagged' => "Your product listing for '{$this->product->name}' has been flagged. Feedback: " . ($this->feedback ?: 'Please review marketplace guidelines.'),
            default => "Your product listing for '{$this->product->name}' status updated to {$statusLabel}.",
        };
        return [
            'type' => 'product_moderation',
            'title' => $statusKey === 'rejected' ? 'Listing Needs Revision' : "Listing {$statusLabel}",
            'message' => $message,
            'url' => route('products.index'),
            'product_id' => $this->product->id,
            'status' => $this->status,
            'rejection_reason' => $this->feedback,
        ];
    }
}
