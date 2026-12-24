<?php
namespace App\Jobs;
use App\Models\OrderDelivery;
use App\Services\Logistics\LalamoveWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
class SyncOrderDeliveryJob implements ShouldBeUnique, ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 3;
    public int $timeout = 60;
    public int $backoff = 10;
    public int $uniqueFor = 86400;
    protected $delivery;
    public function __construct(OrderDelivery $delivery) { $this->delivery = $delivery; }
    public function uniqueId(): string { return (string) $this->delivery->id; }
    public function handle(LalamoveWebhookService $lalamoveWebhookService): void {
        if ($this->delivery->auto_cancelled_at !== null || $this->delivery->status === OrderDelivery::STATUS_COMPLETED) { return; }
        try {
            $lalamoveWebhookService->syncDelivery($this->delivery);
        } catch (\Throwable $e) {
            Log::error('Failed to sync delivery in background job', ['delivery_id' => $this->delivery->id, 'error' => $e->getMessage()]);
            throw $e;
        }
    }
}
