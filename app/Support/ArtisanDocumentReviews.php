<?php
declare(strict_types=1);
namespace App\Support;
use App\Models\ArtisanDocumentReview;
use Illuminate\Database\QueryException;
class ArtisanDocumentReviews {
    public static function sessionKey(int|string $userId): string {
        return "artisan_review_docs_{$userId}";
    }
    public static function available(): bool { return SchemaCapabilities::hasTable('artisan_document_reviews'); }
    public static function keysFor(int|string $userId): array {
        $persisted = self::available()
            ? ArtisanDocumentReview::query()->where('user_id', $userId)->pluck('document_key')->all()
            : [];
        $mirrored = session()->get(self::sessionKey($userId), []);
        $mirrored = is_array($mirrored) ? $mirrored : [];
        return array_values(array_unique(array_merge($persisted, $mirrored)));
    }
    public static function keysForMany(array $userIds): array {
        if (empty($userIds)) { return []; }
        $grouped = [];
        if (self::available()) {
            $rows = ArtisanDocumentReview::query()->whereIn('user_id', $userIds)->get(['user_id', 'document_key']);
            foreach ($rows as $row) { $grouped[$row->user_id][] = $row->document_key; }
        }
        $result = [];
        foreach ($userIds as $userId) {
            $persisted = $grouped[$userId] ?? [];
            $mirrored = session()->get(self::sessionKey($userId), []);
            $mirrored = is_array($mirrored) ? $mirrored : [];
            $result[$userId] = array_values(array_unique(array_merge($persisted, $mirrored)));
        }
        return $result;
    }
    public static function mark(int|string $userId, string $documentKey, ?int $reviewerId = null): array {
        try {
            if (self::available()) {
                ArtisanDocumentReview::query()->updateOrCreate(
                    ['user_id' => $userId, 'document_key' => $documentKey],
                    ['reviewed_by' => $reviewerId, 'reviewed_at' => now()],
                );
            }
        } catch (QueryException $e) {
            report($e);
        }
        $keys = self::keysFor($userId);
        if (!in_array($documentKey, $keys, true)) { $keys[] = $documentKey; }
        session()->put(self::sessionKey($userId), $keys);
        return $keys;
    }
    public static function forgetSession(int|string $userId): void { session()->forget(self::sessionKey($userId)); }
}
