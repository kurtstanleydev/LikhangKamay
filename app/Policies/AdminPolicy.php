<?php
namespace App\Policies;
use App\Models\User;
class AdminPolicy {
    public function adminAction(User $user): bool { return $user->isAdmin(); }
}
