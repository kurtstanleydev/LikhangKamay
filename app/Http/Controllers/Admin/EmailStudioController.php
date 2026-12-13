<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmailTemplateRequest;
use App\Http\Requests\Admin\UpdateEmailTemplateRequest;
use App\Jobs\DispatchEmailStudioBroadcast;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\PlatformActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EmailStudioController extends Controller
{
    /**
     * Get all email templates and user suggestions.
     */
    public function index(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('admin-action');

        if ($request->header('X-Inertia') || (!$request->wantsJson() && !$request->ajax())) {
            return redirect()->route('admin.settings.index', ['tab' => 'email']);
        }

        $templates = EmailTemplate::orderBy('category', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        $search = $request->query('query');
        $users = [];
        if ($search) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
            $users = User::query()
                ->where('name', $like, "%{$search}%")
                ->orWhere('email', $like, "%{$search}%")
                ->orWhere('shop_name', $like, "%{$search}%")
                ->limit(10)
                ->get(['id', 'name', 'email', 'shop_name', 'role', 'avatar']);
        }

        return response()->json([
            'templates' => $templates,
            'users' => $users,
        ]);
    }

    /**
     * Create or update a custom email template.
     */
    public function store(StoreEmailTemplateRequest $request)
    {
        Gate::authorize('admin-action');

        $validated = $request->validated();

        $slug = isset($validated['id']) 
            ? EmailTemplate::where('id', $validated['id'])->value('slug')
            : Str::slug($validated['name']) . '-' . Str::random(4);

        $template = EmailTemplate::updateOrCreate(
            ['id' => $validated['id'] ?? null],
            [
                'slug' => $slug,
                'name' => $validated['name'],
                'subject' => $validated['subject'],
                'headline' => $validated['headline'] ?? null,
                'body' => $validated['body'],
                'button_label' => $validated['button_label'] ?? null,
                'button_url' => $validated['button_url'] ?? null,
                'category' => $validated['category'],
                'created_by_user_id' => Auth::id(),
            ]
        );

        Cache::forget("email_template_{$template->slug}");
        if (!empty($slug) && $slug !== $template->slug) {
            Cache::forget("email_template_{$slug}");
        }

        PlatformActivity::log(
            'EMAIL_TEMPLATE_SAVED',
            "Saved email template: {$template->name} ({$template->slug})"
        );

        if (!$request->header('X-Inertia') && ($request->wantsJson() || $request->ajax())) {
            return response()->json([
                'success' => true,
                'message' => "Email template \"{$template->name}\" saved successfully.",
                'template' => $template,
            ]);
        }

        return back()->with('success', "Email template \"{$template->name}\" saved successfully.");
    }

    /**
     * Update an existing email template.
     */
    public function update(UpdateEmailTemplateRequest $request, EmailTemplate $template)
    {
        Gate::authorize('admin-action');

        $validated = $request->validated();
        $template->update(array_filter([
            'name' => $validated['name'] ?? $template->name,
            'subject' => $validated['subject'] ?? $template->subject,
            'headline' => array_key_exists('headline', $validated) ? $validated['headline'] : $template->headline,
            'body' => $validated['body'] ?? $template->body,
            'button_label' => array_key_exists('button_label', $validated) ? $validated['button_label'] : $template->button_label,
            'button_url' => array_key_exists('button_url', $validated) ? $validated['button_url'] : $template->button_url,
            'category' => $validated['category'] ?? $template->category,
        ]));

        Cache::forget("email_template_{$template->slug}");

        PlatformActivity::log(
            'EMAIL_TEMPLATE_SAVED',
            "Updated email template: {$template->name} ({$template->slug})"
        );

        if (!$request->header('X-Inertia') && ($request->wantsJson() || $request->ajax())) {
            return response()->json([
                'success' => true,
                'message' => "Email template \"{$template->name}\" saved successfully.",
                'template' => $template,
            ]);
        }

        return back()->with('success', "Email template \"{$template->name}\" saved successfully.");
    }

    /**
     * Delete a custom email template.
     */
    public function destroy(Request $request, EmailTemplate $template)
    {
        Gate::authorize('admin-action');

        if ($template->category === 'system') {
            if (!$request->header('X-Inertia') && ($request->wantsJson() || $request->ajax())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Default system templates cannot be deleted.',
                ], 422);
            }
            return back()->with('error', 'Default system templates cannot be deleted.');
        }

        $name = $template->name;
        $slug = $template->slug;
        $template->delete();

        Cache::forget("email_template_{$slug}");

        PlatformActivity::log(
            'EMAIL_TEMPLATE_DELETED',
            "Deleted custom email template: {$name}"
        );

        if (!$request->header('X-Inertia') && ($request->wantsJson() || $request->ajax())) {
            return response()->json([
                'success' => true,
                'message' => "Template \"{$name}\" deleted successfully.",
            ]);
        }

        return back()->with('success', "Template \"{$name}\" deleted successfully.");
    }

    /**
     * Dispatch an email template or custom message to target audience.
     */
    public function dispatch(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('admin-action');

        $validated = $request->validate([
            'target_type' => ['required', 'string', 'in:user,role,email'],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_role' => ['nullable', 'string', 'in:all_artisans,approved_artisans,all_buyers,elite_sellers,premium_sellers'],
            'target_email' => ['nullable', 'email'],
            'subject' => ['required', 'string', 'max:255'],
            'headline' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'button_label' => ['nullable', 'string', 'max:100'],
            'button_url' => ['nullable', 'string', 'max:500'],
            'is_test' => ['nullable', 'boolean'],
        ]);

        $targetUsers = collect();
        $customEmails = [];
        $recipientLabel = '';

        if ($validated['target_type'] === 'user') {
            $user = User::findOrFail($validated['target_user_id']);
            $targetUsers->push($user);
            $recipientLabel = "User {$user->name} ({$user->email})";
        } elseif ($validated['target_type'] === 'email') {
            $customEmails[] = $validated['target_email'];
            $existingUser = User::where('email', $validated['target_email'])->first();
            if ($existingUser) {
                $targetUsers->push($existingUser);
            }
            $recipientLabel = $validated['target_email'];
        } elseif ($validated['target_type'] === 'role') {
            $query = User::query();
            switch ($validated['target_role']) {
                case 'all_artisans':
                    $query->where('role', 'artisan');
                    $recipientLabel = 'All Artisans';
                    break;
                case 'approved_artisans':
                    $query->where('role', 'artisan')->where('artisan_status', 'approved');
                    $recipientLabel = 'All Approved Artisans';
                    break;
                case 'all_buyers':
                    $query->where('role', 'buyer');
                    $recipientLabel = 'All Buyers';
                    break;
                case 'elite_sellers':
                    $query->where('role', 'artisan')->where('premium_tier', 'super_premium');
                    $recipientLabel = 'Elite Sellers';
                    break;
                case 'premium_sellers':
                    $query->where('role', 'artisan')->where('premium_tier', 'premium');
                    $recipientLabel = 'Premium Sellers';
                    break;
            }
            $targetUsers = $query->limit(200)->get();
        }

        if ($targetUsers->isEmpty() && empty($customEmails)) {
            if ($request->header('X-Inertia')) {
                return back()->with('error', 'No valid target recipients found for the selected criteria.');
            }
            return response()->json([
                'success' => false,
                'message' => 'No valid target recipients found for the selected criteria.',
            ], 422);
        }

        $startTime = microtime(true);

        try {
            $targetUserIds = $targetUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $registeredEmails = $targetUsers->pluck('email')->filter()->map(fn ($email) => strtolower((string) $email))->all();
            $standaloneEmails = array_values(array_filter(
                $customEmails,
                fn (string $email) => !in_array(strtolower($email), $registeredEmails, true)
            ));

            $dispatchedCount = count($targetUserIds) + count($standaloneEmails);

            DispatchEmailStudioBroadcast::dispatch(
                targetUserIds: $targetUserIds,
                standaloneEmails: $standaloneEmails,
                subjectText: $validated['subject'],
                headlineText: $validated['headline'] ?? null,
                bodyText: $validated['body'],
                buttonLabel: $validated['button_label'] ?? null,
                buttonUrl: $validated['button_url'] ?? null,
                fallbackActionUrl: url('/'),
            );

            $latency = round((microtime(true) - $startTime) * 1000);
            $activeDriver = config('mail.default', 'smtp');

            PlatformActivity::log(
                'EMAIL_DISPATCH',
                "Queued template email & in-app broadcast \"{$validated['subject']}\" to {$dispatchedCount} recipient(s) ({$recipientLabel})"
            );

            if ($request->header('X-Inertia')) {
                return back()->with('success', "Successfully dispatched email to {$dispatchedCount} recipient(s) [Target: {$recipientLabel}].");
            }

            return response()->json([
                'success' => true,
                'message' => "Successfully dispatched email to {$dispatchedCount} recipient(s) [Target: {$recipientLabel}].",
                'dispatched_count' => $dispatchedCount,
                'latency_ms' => $latency,
                'driver' => $activeDriver,
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::error("Email Studio dispatch failed: " . $e->getMessage());

            if ($request->header('X-Inertia')) {
                return back()->with('error', 'Email dispatch failed: ' . $e->getMessage());
            }

            return response()->json([
                'success' => false,
                'message' => 'Email dispatch failed: ' . $e->getMessage(),
            ], 500);
        }
    }
}
