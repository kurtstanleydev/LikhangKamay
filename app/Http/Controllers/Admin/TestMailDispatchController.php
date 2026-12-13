<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\TestMailDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class TestMailDispatchController extends Controller
{
    public function __construct(
        private readonly TestMailDispatchService $dispatchService
    ) {}

    /**
     * Dispatch a test system notification email to the specified target address.
     */
    public function dispatchTestEmail(Request $request): JsonResponse
    {
        Gate::authorize('admin-action');

        $validated = $request->validate([
            'email' => ['required', 'email'],
            'template' => ['required', 'string', Rule::in(TestMailDispatchService::SUPPORTED_TEMPLATES)],
        ]);

        $email = $validated['email'];
        $template = $validated['template'];
        $startTime = microtime(true);

        try {
            $templateLabel = $this->dispatchService->dispatch($email, $template);

            return response()->json([
                'success' => true,
                'message' => "Sample template \"{$templateLabel}\" dispatched successfully to {$email}.",
                'latency_ms' => round((microtime(true) - $startTime) * 1000),
                'driver' => config('mail.default', 'smtp'),
                'template' => $template,
                'target' => $email,
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error("Test mail dispatch failed for template {$template}: " . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Mail delivery failed: ' . $e->getMessage(),
                'template' => $template,
                'target' => $email,
            ], 500);
        }
    }
}
