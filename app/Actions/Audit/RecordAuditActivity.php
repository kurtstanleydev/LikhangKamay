<?php
namespace App\Actions\Audit;
use App\Models\PlatformActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
class RecordAuditActivity {
    public function execute(string $action, string $description, ?Model $subject = null, array $diff = [], ?int $actorId = null, ?Request $request = null): PlatformActivity {
        $req = $request ?: (app()->bound('request') ? request() : null);
        $metadata = array_merge([
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id' => $subject?->getKey(),
            'diff' => $diff,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() ? substr((string) $req->userAgent(), 0, 255) : null,
        ], $diff);
        return PlatformActivity::create(['user_id' => $actorId ?? auth()->id(), 'action' => $action, 'description' => $description, 'metadata' => $metadata]);
    }
}
