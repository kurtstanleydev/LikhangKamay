<?php
declare(strict_types=1);
namespace App\Events;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
class ShopSettingsUpdated {
    use Dispatchable, SerializesModels;
    public function __construct(public readonly User $seller, public readonly ?User $actor, public readonly array $before, public readonly array $lines) {}
}
