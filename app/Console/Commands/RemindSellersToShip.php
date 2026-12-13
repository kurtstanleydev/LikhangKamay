<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class RemindSellersToShip extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'orders:remind-shipping';
    protected $description = 'Remind sellers to ship orders waiting for > 3 days';

    public function handle()
    {
        $this->info('Checking for stale shipments...');
        $deadline = hrtime(true) + 8_000_000_000;
        $sentCount = 0;

        // Find orders: Accepted, older than 3 days, reminder NOT sent
        \App\Models\Order::with('artisan')
            ->where('status', 'Accepted')
            ->where('shipment_reminder_sent', \Illuminate\Support\Facades\DB::raw('false'))
            ->where('accepted_at', '<', now()->subDays(3))
            ->chunkById(50, function ($orders) use ($deadline, &$sentCount) {
                foreach ($orders as $order) {
                    if (hrtime(true) >= $deadline) {
                        return false;
                    }

                    /** @var \App\Models\Order $order */
                    $artisan = $order->artisan;

                    if ($artisan && $artisan->email) {
                        try {
                            \Illuminate\Support\Facades\Mail::to($artisan->email)->queue(new \App\Mail\ShipmentReminder($order));

                            // Mark as sent
                            $order->update(['shipment_reminder_sent' => true]);
                            $sentCount++;

                            $this->info("Queued reminder for Order #{$order->order_number} to {$artisan->name}");
                        } catch (\Exception $e) {
                            $this->error("Failed to queue reminder for Order #{$order->order_number}: " . $e->getMessage());
                        }
                    }
                }

                return true;
            });

        if ($sentCount === 0) {
            $this->info('No reminders to send.');
            return;
        }

        $this->info('Done.');
    }
}
