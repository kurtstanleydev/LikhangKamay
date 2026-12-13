<?php

declare(strict_types=1);

namespace App\Services;

use App\Casts\PostgresCompatibleBoolean;
use App\Models\Order;
use App\Models\PlatformActivity;
use App\Models\PlatformPolicy;
use App\Models\User;
use App\Models\UserPolicyConsent;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PolicyService
{
    private const CACHE_TTL_SECONDS = 300;

    /**
     * @var array<string, bool>
     */
    private array $tableExistsMemo = [];

    /**
     * Request-level memoization for resolved active policies.
     *
     * @var array<string, PlatformPolicy|false>
     */
    private array $activePolicyMemo = [];

    public static function cacheKey(string $type): string
    {
        return "platform_policy_active_{$type}";
    }

    public function clearPolicyCache(?string $type = null): void
    {
        $this->tableExistsMemo = [];
        $this->activePolicyMemo = [];

        if ($type !== null) {
            Cache::forget(self::cacheKey($type));
            return;
        }

        foreach (PlatformPolicy::ALL_TYPES as $policyType) {
            Cache::forget(self::cacheKey($policyType));
        }
    }

    /**
     * Execute a database/cache callback inside a savepoint when already inside an
     * outer transaction so caught failures never leave PostgreSQL in 25P02 aborted state.
     *
     * @template T
     * @param  callable(): T  $callback
     * @param  T  $fallback
     * @return T
     */
    private function rescueSavepointSafe(callable $callback, mixed $fallback = null): mixed
    {
        return rescue(
            fn () => DB::transactionLevel() > 0 ? DB::transaction($callback) : $callback(),
            $fallback,
            report: false
        );
    }

    private function tableExists(string $table): bool
    {
        return \App\Support\SchemaCapabilities::hasTable($table);
    }

    public function getActivePolicy(string $type): ?PlatformPolicy
    {
        if (array_key_exists($type, $this->activePolicyMemo)) {
            $memo = $this->activePolicyMemo[$type];
            return $memo instanceof PlatformPolicy ? $memo : null;
        }

        $cached = $this->rescueSavepointSafe(fn () => Cache::get(self::cacheKey($type)), null);
        if ($cached instanceof PlatformPolicy) {
            $this->activePolicyMemo[$type] = $cached;
            return $cached;
        }
        if ($cached === false) {
            $this->activePolicyMemo[$type] = false;
            return null;
        }

        $policy = $this->rescueSavepointSafe(function () use ($type) {
            if (!$this->tableExists('platform_policies')) {
                return null;
            }

            return PlatformPolicy::query()
                ->ofType($type)
                ->active()
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->first();
        }, null);

        $this->activePolicyMemo[$type] = $policy ?? false;
        $this->rescueSavepointSafe(
            fn () => Cache::put(self::cacheKey($type), $policy ?? false, self::CACHE_TTL_SECONDS)
        );

        return $policy;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializePolicyRecord(?PlatformPolicy $policy, string $type): array
    {
        $fallback = self::defaultPolicyDefinitions()[$type] ?? [
            'title' => Str::headline($type),
            'version' => '1.0',
            'content_markdown' => '',
            'structured_criteria' => null,
        ];

        $contentMarkdown = $policy?->content_markdown ?? $fallback['content_markdown'];
        $parsed = self::parseMarkdownSections($contentMarkdown);
        $criteria = $policy?->structured_criteria ?? $fallback['structured_criteria'];

        if ($type === PlatformPolicy::TYPE_RETURN_REFUND) {
            $criteria = $this->normalizeReturnCriteria(is_array($criteria) ? $criteria : []);
        }

        return [
            'id' => $policy?->id,
            'type' => $type,
            'title' => $policy?->title ?? $fallback['title'],
            'version' => $policy?->version ?? $fallback['version'],
            'content_markdown' => $contentMarkdown,
            'intro' => $parsed['intro'],
            'sections' => $parsed['sections'],
            'structured_criteria' => $criteria,
            'published_at' => $policy?->published_at?->toIso8601String(),
            'published_at_formatted' => $policy?->published_at?->format('F j, Y'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSerializedActivePolicy(string $type): array
    {
        return $this->serializePolicyRecord($this->getActivePolicy($type), $type);
    }

    /**
     * @param  array<int, string>  $types
     * @return array<string, array<string, mixed>>
     */
    public function getSerializedActivePolicies(array $types): array
    {
        $result = [];
        foreach ($types as $type) {
            $result[$type] = $this->getSerializedActivePolicy($type);
        }

        return $result;
    }

    public function getReturnWindowHours(): int
    {
        $policy = $this->getSerializedActivePolicy(PlatformPolicy::TYPE_RETURN_REFUND);
        $hours = (int) ($policy['structured_criteria']['return_window_hours'] ?? 24);

        return max(1, $hours);
    }

    public function getWarrantyExpirationTimestamp(?Carbon $from = null): Carbon
    {
        return ($from ?? now())->copy()->addHours($this->getReturnWindowHours());
    }

    public function resolveDeliveryWindowHoursForOrder(Order $order): int
    {
        if ($order->delivered_at && $order->warranty_expires_at && $order->warranty_expires_at->greaterThan($order->delivered_at)) {
            $hours = (int) round($order->delivered_at->diffInMinutes($order->warranty_expires_at) / 60);
            if ($hours >= 1) {
                return $hours;
            }
        }

        return $this->getReturnWindowHours();
    }

    /**
     * Publish a new policy version and mark it active.
     *
     * @param  array<string, mixed>  $data
     */
    public function publishPolicyVersion(string $type, array $data, User $actor): PlatformPolicy
    {
        if (!in_array($type, PlatformPolicy::ALL_TYPES, true)) {
            throw new \InvalidArgumentException("Unsupported policy type: {$type}");
        }

        $policy = DB::transaction(function () use ($type, $data, $actor) {
            $existingVersions = PlatformPolicy::query()
                ->ofType($type)
                ->pluck('version')
                ->all();

            $version = trim((string) ($data['version'] ?? ''));
            if ($version === '') {
                $version = $this->suggestNextVersion($existingVersions);
            }

            if (PlatformPolicy::query()->ofType($type)->where('version', $version)->exists()) {
                throw new \RuntimeException("Version {$version} already exists for this policy. Please provide a new version number.");
            }

            PlatformPolicy::query()
                ->ofType($type)
                ->where('is_active', PostgresCompatibleBoolean::dbVal(true))
                ->update(['is_active' => PostgresCompatibleBoolean::dbVal(false)]);

            $structuredCriteria = $data['structured_criteria'] ?? null;
            if ($type === PlatformPolicy::TYPE_RETURN_REFUND) {
                $structuredCriteria = $this->normalizeReturnCriteria(is_array($structuredCriteria) ? $structuredCriteria : []);
            }

            return PlatformPolicy::create([
                'type' => $type,
                'title' => trim((string) $data['title']),
                'version' => $version,
                'content_markdown' => trim((string) $data['content_markdown']),
                'structured_criteria' => $structuredCriteria,
                'is_active' => true,
                'published_at' => now(),
                'created_by' => $actor->id,
            ]);
        });

        $this->clearPolicyCache($type);

        rescue(function () use ($policy, $actor) {
            PlatformActivity::log(
                'POLICY_PUBLISHED',
                "Published {$policy->title} v{$policy->version} ({$policy->type})",
                [
                    'policy_id' => $policy->id,
                    'type' => $policy->type,
                    'version' => $policy->version,
                    'actor_id' => $actor->id,
                ]
            );
        }, report: false);

        return $policy;
    }

    public function activatePolicyVersion(PlatformPolicy $policy, User $actor): PlatformPolicy
    {
        DB::transaction(function () use ($policy) {
            PlatformPolicy::query()
                ->ofType($policy->type)
                ->where('is_active', PostgresCompatibleBoolean::dbVal(true))
                ->update(['is_active' => PostgresCompatibleBoolean::dbVal(false)]);

            $policy->update([
                'is_active' => true,
                'published_at' => $policy->published_at ?? now(),
            ]);
        });

        $this->clearPolicyCache($policy->type);

        rescue(function () use ($policy, $actor) {
            PlatformActivity::log(
                'POLICY_ACTIVATED',
                "Activated {$policy->title} v{$policy->version} ({$policy->type})",
                [
                    'policy_id' => $policy->id,
                    'type' => $policy->type,
                    'version' => $policy->version,
                    'actor_id' => $actor->id,
                ]
            );
        }, report: false);

        return $policy->fresh();
    }

    /**
     * @param  array<string, mixed>|null  $criteriaAcknowledged
     */
    public function recordUserConsent(
        User $user,
        string $type,
        string $context,
        ?Request $request = null,
        ?int $orderId = null,
        ?array $criteriaAcknowledged = null,
        ?PlatformPolicy $explicitPolicy = null
    ): ?UserPolicyConsent {
        return rescue(function () use ($user, $type, $context, $request, $orderId, $criteriaAcknowledged, $explicitPolicy) {
            $persist = function () use ($user, $type, $context, $request, $orderId, $criteriaAcknowledged, $explicitPolicy) {
                if (!$this->tableExists('user_policy_consents')) {
                    return null;
                }

                $policy = $explicitPolicy ?? $this->getActivePolicy($type);
                $fallback = self::defaultPolicyDefinitions()[$type] ?? ['version' => '1.0'];
                $req = $request ?? request();

                return UserPolicyConsent::create([
                    'user_id' => $user->id,
                    'platform_policy_id' => $policy?->id,
                    'policy_type' => $type,
                    'policy_version' => $policy?->version ?? ($fallback['version'] ?? '1.0'),
                    'context' => $context,
                    'order_id' => $orderId,
                    'criteria_acknowledged' => $criteriaAcknowledged,
                    'accepted_at' => now(),
                    'ip_address' => $req?->ip(),
                    'user_agent' => $req?->userAgent() ? Str::limit((string) $req->userAgent(), 1000, '') : null,
                ]);
            };

            return DB::transactionLevel() > 0
                ? DB::transaction($persist)
                : $persist();
        }, null, report: false);
    }

    /**
     * Dynamically evaluate active return/refund criteria before buyer dispute creation.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, mixed>  $photos
     * @return array<string, mixed>
     * @throws \RuntimeException
     */
    public function evaluateReturnCriteria(Order $order, array $input, array $photos, bool $requireStructuredFields = false): array
    {
        if ($order->status !== 'Completed') {
            throw new \RuntimeException('This order is not completed.');
        }

        $activePolicy = $this->getActivePolicy(PlatformPolicy::TYPE_RETURN_REFUND);
        $serialized = $this->getSerializedActivePolicy(PlatformPolicy::TYPE_RETURN_REFUND);
        $criteria = $serialized['structured_criteria'] ?? [];
        $windowHours = max(1, (int) ($criteria['return_window_hours'] ?? 24));

        $completionDate = $order->received_at ?? $order->updated_at;
        if ($order->warranty_expires_at) {
            if ($order->received_at && $order->warranty_expires_at->lessThanOrEqualTo($order->received_at)) {
                $warrantyExpires = $order->received_at->copy()->addHours($windowHours);
            } else {
                $warrantyExpires = $order->warranty_expires_at;
            }
        } else {
            $warrantyExpires = $completionDate ? $completionDate->copy()->addHours($windowHours) : null;
        }

        if (!$warrantyExpires || now()->greaterThan($warrantyExpires)) {
            $windowLabel = $windowHours % 24 === 0
                ? (($windowHours / 24) === 1 ? '1 day' : ($windowHours / 24) . ' days')
                : "{$windowHours} hours";
            throw new \RuntimeException("Dispute window has expired. Disputes must be filed within {$windowLabel} of receiving the order.");
        }

        if (empty($photos)) {
            throw new \RuntimeException('At least 1 proof photo is required.');
        }

        $maxPhotos = max(1, min(5, (int) ($criteria['max_photos'] ?? 5)));
        if (count($photos) > $maxPhotos) {
            throw new \RuntimeException("You may upload at most {$maxPhotos} proof photos.");
        }

        $mandatoryAngles = collect($criteria['mandatory_photo_angles'] ?? [])
            ->filter(fn ($angle) => is_array($angle) && ($angle['required'] ?? true))
            ->values();

        $hasStructuredSubmission = $requireStructuredFields
            || array_key_exists('policy_id', $input)
            || array_key_exists('damage_reason_code', $input)
            || array_key_exists('checklist_confirmations', $input)
            || array_key_exists('photo_angle_keys', $input);

        if ($hasStructuredSubmission && $mandatoryAngles->isNotEmpty() && count($photos) < $mandatoryAngles->count()) {
            $labels = $mandatoryAngles->pluck('label')->filter()->implode(', ');
            throw new \RuntimeException(
                "At least {$mandatoryAngles->count()} proof photos are required ({$labels})."
            );
        }

        $enabledReasons = collect($criteria['eligible_reasons'] ?? [])
            ->filter(fn ($r) => is_array($r) && ($r['enabled'] ?? true))
            ->keyBy('code');

        $selectedReasonCode = isset($input['damage_reason_code']) ? trim((string) $input['damage_reason_code']) : null;
        $selectedReasonLabel = null;

        if ($hasStructuredSubmission) {
            if ($enabledReasons->isNotEmpty()) {
                if (!$selectedReasonCode || !$enabledReasons->has($selectedReasonCode)) {
                    throw new \RuntimeException('Please select an eligible return/refund reason from the active policy criteria.');
                }
                $selectedReasonLabel = (string) ($enabledReasons->get($selectedReasonCode)['label'] ?? $selectedReasonCode);
            }

            $requiredChecklist = collect($criteria['checklist_items'] ?? [])
                ->filter(fn ($item) => is_array($item) && ($item['required'] ?? true))
                ->values();

            $confirmedKeys = collect($input['checklist_confirmations'] ?? [])
                ->map(fn ($k) => (string) $k)
                ->filter()
                ->values()
                ->all();

            foreach ($requiredChecklist as $item) {
                $key = (string) ($item['key'] ?? '');
                if ($key !== '' && !in_array($key, $confirmedKeys, true)) {
                    throw new \RuntimeException('All required return eligibility criteria must be confirmed before filing a dispute.');
                }
            }

            $providedAngleKeys = collect($input['photo_angle_keys'] ?? [])
                ->map(fn ($k) => (string) $k)
                ->values()
                ->all();

            foreach ($mandatoryAngles as $angle) {
                $angleKey = (string) ($angle['key'] ?? '');
                if ($angleKey !== '' && !in_array($angleKey, $providedAngleKeys, true)) {
                    $label = (string) ($angle['label'] ?? $angleKey);
                    throw new \RuntimeException("Missing required proof photo for angle: {$label}.");
                }
            }
        }

        $allAnglesByKey = collect($criteria['mandatory_photo_angles'] ?? [])->keyBy('key');
        $providedAngleKeys = array_values((array) ($input['photo_angle_keys'] ?? []));
        $photoAngleRecords = [];
        foreach (array_values($photos) as $index => $photo) {
            $angleKey = $providedAngleKeys[$index] ?? ($index < $mandatoryAngles->count() ? ($mandatoryAngles[$index]['key'] ?? "angle_{$index}") : "extra_{$index}");
            $angleDef = $allAnglesByKey->get($angleKey);
            $photoAngleRecords[] = [
                'index' => $index,
                'angle_key' => (string) $angleKey,
                'angle_label' => is_array($angleDef) ? (string) ($angleDef['label'] ?? $angleKey) : 'Additional Angle',
            ];
        }

        $confirmedKeys = array_values(array_filter(array_map('strval', (array) ($input['checklist_confirmations'] ?? []))));
        $checklistSnapshot = collect($criteria['checklist_items'] ?? [])
            ->filter(fn ($item) => is_array($item))
            ->map(function ($item) use ($confirmedKeys, $hasStructuredSubmission) {
                $key = (string) ($item['key'] ?? '');
                return [
                    'key' => $key,
                    'label' => (string) ($item['label'] ?? $key),
                    'required' => (bool) ($item['required'] ?? true),
                    'confirmed' => $hasStructuredSubmission && in_array($key, $confirmedKeys, true),
                ];
            })
            ->values()
            ->all();

        return [
            'policy' => $activePolicy,
            'policy_id' => $activePolicy?->id,
            'policy_version' => $serialized['version'],
            'damage_reason_code' => $selectedReasonCode,
            'damage_reason_label' => $selectedReasonLabel,
            'criteria_checklist' => $checklistSnapshot,
            'photo_angles' => $photoAngleRecords,
            'has_explicit_consent' => $hasStructuredSubmission,
        ];
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    public function normalizeReturnCriteria(array $criteria): array
    {
        $defaults = self::defaultReturnCriteria();

        $windowHours = max(1, min(720, (int) ($criteria['return_window_hours'] ?? $defaults['return_window_hours'])));
        $maxPhotos = max(1, min(5, (int) ($criteria['max_photos'] ?? $defaults['max_photos'])));

        $reasons = collect($criteria['eligible_reasons'] ?? $defaults['eligible_reasons'])
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['label'] ?? '')) !== '')
            ->map(function ($item, $idx) {
                $label = trim((string) $item['label']);
                $code = trim((string) ($item['code'] ?? ''));
                if ($code === '') {
                    $code = Str::slug($label, '_') ?: "reason_{$idx}";
                }
                return [
                    'code' => $code,
                    'label' => $label,
                    'requires_description' => (bool) ($item['requires_description'] ?? true),
                    'enabled' => (bool) ($item['enabled'] ?? true),
                ];
            })
            ->values()
            ->all();

        $angles = collect($criteria['mandatory_photo_angles'] ?? $defaults['mandatory_photo_angles'])
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['label'] ?? '')) !== '')
            ->take(5)
            ->map(function ($item, $idx) {
                $label = trim((string) $item['label']);
                $key = trim((string) ($item['key'] ?? ''));
                if ($key === '') {
                    $key = Str::slug($label, '_') ?: "angle_{$idx}";
                }
                return [
                    'key' => $key,
                    'label' => $label,
                    'required' => (bool) ($item['required'] ?? true),
                ];
            })
            ->values()
            ->all();

        $checklist = collect($criteria['checklist_items'] ?? $defaults['checklist_items'])
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['label'] ?? '')) !== '')
            ->map(function ($item, $idx) {
                $label = trim((string) $item['label']);
                $key = trim((string) ($item['key'] ?? ''));
                if ($key === '') {
                    $key = Str::slug($label, '_') ?: "criterion_{$idx}";
                }
                return [
                    'key' => $key,
                    'label' => $label,
                    'required' => (bool) ($item['required'] ?? true),
                ];
            })
            ->values()
            ->all();

        $requiredAnglesCount = collect($angles)->filter(fn ($angle) => (bool) ($angle['required'] ?? false))->count();
        $maxPhotos = max($maxPhotos, min(5, $requiredAnglesCount));

        return [
            'return_window_hours' => $windowHours,
            'max_photos' => $maxPhotos,
            'eligible_reasons' => $reasons,
            'mandatory_photo_angles' => $angles,
            'checklist_items' => $checklist,
        ];
    }

    /**
     * @param  array<int, string>  $existingVersions
     */
    private function suggestNextVersion(array $existingVersions): string
    {
        $maxMajor = 1;
        $maxMinor = 0;

        foreach ($existingVersions as $ver) {
            if (preg_match('/^(\d+)\.(\d+)/', (string) $ver, $matches)) {
                $major = (int) $matches[1];
                $minor = (int) $matches[2];
                if ($major > $maxMajor || ($major === $maxMajor && $minor >= $maxMinor)) {
                    $maxMajor = $major;
                    $maxMinor = $minor + 1;
                }
            }
        }

        if (empty($existingVersions)) {
            return '1.0';
        }

        return "{$maxMajor}.{$maxMinor}";
    }

    /**
     * @return array{intro: string, sections: array<int, array{title: string, content: string}>}
     */
    public static function parseMarkdownSections(string $markdown): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($markdown));
        if ($normalized === '') {
            return ['intro' => '', 'sections' => []];
        }

        $lines = explode("\n", $normalized);
        $introLines = [];
        $sections = [];
        $currentTitle = null;
        $currentLines = [];

        foreach ($lines as $line) {
            if (preg_match('/^##\s+(.+)$/', $line, $matches)) {
                if ($currentTitle !== null) {
                    $sections[] = [
                        'title' => trim($currentTitle),
                        'content' => trim(implode("\n", $currentLines)),
                    ];
                }
                $currentTitle = trim($matches[1]);
                $currentLines = [];
                continue;
            }

            if ($currentTitle === null) {
                $introLines[] = $line;
            } else {
                $currentLines[] = $line;
            }
        }

        if ($currentTitle !== null) {
            $sections[] = [
                'title' => trim($currentTitle),
                'content' => trim(implode("\n", $currentLines)),
            ];
        } elseif (empty($sections) && !empty($introLines)) {
            $sections[] = [
                'title' => 'Policy Overview',
                'content' => trim(implode("\n", $introLines)),
            ];
            $introLines = [];
        }

        return [
            'intro' => trim(implode("\n", $introLines)),
            'sections' => $sections,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultReturnCriteria(): array
    {
        return [
            'return_window_hours' => 24,
            'max_photos' => 5,
            'eligible_reasons' => [
                [
                    'code' => 'damaged_in_transit',
                    'label' => 'Item arrived damaged or broken',
                    'requires_description' => true,
                    'enabled' => true,
                ],
                [
                    'code' => 'defective_craftsmanship',
                    'label' => 'Structural or glaze defect',
                    'requires_description' => true,
                    'enabled' => true,
                ],
                [
                    'code' => 'wrong_item',
                    'label' => 'Wrong item or variant received',
                    'requires_description' => true,
                    'enabled' => true,
                ],
                [
                    'code' => 'missing_parts',
                    'label' => 'Missing components or incomplete order',
                    'requires_description' => true,
                    'enabled' => true,
                ],
                [
                    'code' => 'significantly_not_as_described',
                    'label' => 'Significantly different from listing',
                    'requires_description' => true,
                    'enabled' => true,
                ],
            ],
            'mandatory_photo_angles' => [
                [
                    'key' => 'item_defect',
                    'label' => 'Item Defect / Damage Close-up',
                    'required' => true,
                ],
                [
                    'key' => 'shipping_packaging',
                    'label' => 'Shipping Packaging & Waybill',
                    'required' => true,
                ],
            ],
            'checklist_items' => [
                [
                    'key' => 'within_window',
                    'label' => 'I am submitting this claim within the active return inspection window after delivery.',
                    'required' => true,
                ],
                [
                    'key' => 'unmodified_item',
                    'label' => 'The item has not been altered, used, or intentionally damaged after receipt.',
                    'required' => true,
                ],
                [
                    'key' => 'accurate_evidence',
                    'label' => 'My uploaded photos accurately show the defect and shipping packaging.',
                    'required' => true,
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    /** @var array<string, string> */
    private static array $defaultMarkdownCache = [];

    private static function loadDefaultMarkdown(string $filename): string
    {
        if (isset(self::$defaultMarkdownCache[$filename])) {
            return self::$defaultMarkdownCache[$filename];
        }

        $path = resource_path("markdown/policies/{$filename}.md");
        $raw = is_file($path) ? (string) file_get_contents($path) : '';

        return self::$defaultMarkdownCache[$filename] = trim(str_replace("\r\n", "\n", $raw));
    }

    public static function defaultPolicyDefinitions(): array
    {
        return [
            PlatformPolicy::TYPE_RETURN_REFUND => [
                'title' => 'Return, Refund & Replacement Policy',
                'version' => '1.0',
                'structured_criteria' => self::defaultReturnCriteria(),
                'content_markdown' => self::loadDefaultMarkdown('return_refund'),
            ],
            PlatformPolicy::TYPE_TERMS_OF_SERVICE => [
                'title' => 'Terms of Service',
                'version' => '1.0',
                'structured_criteria' => null,
                'content_markdown' => self::loadDefaultMarkdown('terms_of_service'),
            ],
            PlatformPolicy::TYPE_PRIVACY_POLICY => [
                'title' => 'Privacy Policy',
                'version' => '1.0',
                'structured_criteria' => null,
                'content_markdown' => self::loadDefaultMarkdown('privacy_policy'),
            ],
            PlatformPolicy::TYPE_SELLER_AGREEMENT => [
                'title' => 'Seller Agreement',
                'version' => '1.0',
                'structured_criteria' => null,
                'content_markdown' => self::loadDefaultMarkdown('seller_agreement'),
            ],
            PlatformPolicy::TYPE_SELLER_PRIVACY => [
                'title' => 'Seller Data Privacy Policy',
                'version' => '1.0',
                'structured_criteria' => null,
                'content_markdown' => self::loadDefaultMarkdown('seller_privacy'),
            ],
            PlatformPolicy::TYPE_SUPPLIER_AGREEMENT => [
                'title' => 'Wholesale Supplier Agreement',
                'version' => '1.0',
                'structured_criteria' => null,
                'content_markdown' => self::loadDefaultMarkdown('supplier_agreement'),
            ],
            PlatformPolicy::TYPE_SUPPLIER_PRIVACY => [
                'title' => 'Supplier Data Privacy Policy',
                'version' => '1.0',
                'structured_criteria' => null,
                'content_markdown' => self::loadDefaultMarkdown('supplier_privacy'),
            ],
        ];
    }
}
