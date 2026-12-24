<?php
namespace App\Console\Commands;
use App\Actions\Seller\Subscription\ProcessSubscriptionLifecycle;
use Illuminate\Console\Command;
class ProcessSubscriptionLifecycleCommand extends Command {
    protected $signature = 'subscriptions:process-lifecycle';
    protected $description = 'Process subscription lifecycle events, period expirations, and graceful downgrades.';
    public function handle(ProcessSubscriptionLifecycle $action): int {
        $this->info('Processing subscription lifecycle and expirations...');
        $result = $action->execute();
        $this->info("Completed: {$result['downgraded_count']} expired subscription(s) gracefully transitioned, {$result['failed_transactions_count']} stale checkout transaction(s) marked failed.");
        return Command::SUCCESS;
    }
}
