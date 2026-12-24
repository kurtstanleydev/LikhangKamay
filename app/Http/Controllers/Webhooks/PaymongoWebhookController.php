<?php
namespace App\Http\Controllers\Webhooks;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\Order;
use App\Models\SubscriptionTransaction;
use App\Services\OrderPaymentReconciliationService;
use App\Services\SubscriptionService;
class PaymongoWebhookController extends Controller {
    protected OrderPaymentReconciliationService $reconciliationService;
    public function __construct(OrderPaymentReconciliationService $reconciliationService) { $this->reconciliationService = $reconciliationService; }
    public function handle(Request $request) {
        if ($signatureResponse = $this->verifyWebhookSignature($request)) { return $signatureResponse; }
        $payload = $request->all();
        Log::info('PayMongo Webhook Received', ['payload' => $payload]);
        $eventType = $payload['data']['attributes']['type'] ?? null;
        $eventData = $payload['data']['attributes']['data'] ?? null;
        if (!$eventData) { return response()->json(['status' => 'ignored']); }
        return match ($eventType) {
            'checkout_session.payment.paid' => $this->handleCheckoutSessionPaid($eventData),
            'payment.paid' => $this->handlePaymentPaid($eventData),
            'payment.failed', 'checkout_session.payment.failed' => $this->handlePaymentFailed($eventData),
            default => response()->json(['status' => 'ignored']),
        };
    }
    private function verifyWebhookSignature(Request $request): ?\Illuminate\Http\JsonResponse {
        $signatureHeader = $request->header('Paymongo-Signature');
        $webhookSecret = config('services.paymongo.webhook_secret');
        if (app()->environment('production') || !empty($webhookSecret)) {
            if (!$signatureHeader) {
                Log::warning('PayMongo Webhook: Missing signature header');
                return response()->json(['message' => 'Unauthorized'], 401);
            }
            if (!$webhookSecret) {
                Log::error('PayMongo Webhook: Webhook secret key is missing in config');
                return response()->json(['message' => 'Internal Server Error'], 500);
            }
            $parts = explode(',', $signatureHeader);
            $timestamp = null;
            $signature = null;
            foreach ($parts as $part) {
                $subParts = explode('=', $part, 2);
                if (count($subParts) === 2) {
                    $key = trim($subParts[0]);
                    $val = trim($subParts[1]);
                    if ($key === 't') {
                        $timestamp = $val;
                    } elseif ($key === 'v1') {
                        $signature = $val;
                    }
                }
            }
            if (!$timestamp || !$signature) {
                Log::warning('PayMongo Webhook: Invalid signature header format', ['header' => $signatureHeader]);
                return response()->json(['message' => 'Unauthorized'], 401);
            }
            if (abs(time() - (int) $timestamp) > 300) {
                Log::warning('PayMongo Webhook: Timestamp difference too large', ['timestamp' => $timestamp]);
                return response()->json(['message' => 'Unauthorized'], 401);
            }
            $payload = $request->getContent();
            $signedPayload = $timestamp . '.' . $payload;
            $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);
            if (!hash_equals($expectedSignature, $signature)) {
                Log::warning('PayMongo Webhook: Signature mismatch', ['expected' => $expectedSignature, 'received' => $signature]);
                return response()->json(['message' => 'Unauthorized'], 401);
            }
        }
        return null;
    }
    private function handleCheckoutSessionPaid(array $sessionData): \Illuminate\Http\JsonResponse {
        $sessionId = $sessionData['id'] ?? null;
        $order = $this->reconciliationService->handleWebhookSession($sessionData);
        if ($order) {
            Log::info('Order reconciled and marked as paid via checkout_session.payment.paid Webhook', ['order_id' => $order->id, 'order_number' => $order->order_number, 'session_id' => $sessionId]);
            return response()->json(['status' => 'success']);
        }
        $commissionType = $sessionData['attributes']['metadata']['type'] ?? null;
        $commissionId = $sessionData['attributes']['metadata']['commission_id'] ?? null;
        $commission = null;
        if (in_array($commissionType, ['commission_deposit', 'commission_balance'], true) && $commissionId) {
            $commission = \App\Models\CustomCommission::find($commissionId);
        } elseif ($sessionId) {
            $commission = \App\Models\CustomCommission::where('paymongo_deposit_session_id', $sessionId)->orWhere('paymongo_balance_session_id', $sessionId)->first();
            if ($commission) {
                $commissionType = ($commission->paymongo_deposit_session_id === $sessionId)
                    ? 'commission_deposit'
                    : 'commission_balance';
            }
        }
        if ($commission) {
            $paymentId = $sessionData['attributes']['payments'][0]['id'] ?? $sessionId;
            $method = $sessionData['attributes']['payment_method_used'] ?? 'PayMongo';
            if ($commission->isCancelled()) {
                Log::error('PayMongo webhook received payment for CANCELLED custom commission', ['commission_id' => $commission->id, 'session_id' => $sessionId, 'payment_id' => $paymentId, 'type' => $commissionType]);
                return response()->json(['status' => 'ignored']);
            }
            if ($commissionType === 'commission_deposit' && $commission->isAwaitingDeposit()) {
                app(\App\Services\CustomCommissionService::class)->recordDepositPaid($commission, $method, $paymentId);
                Log::info('Custom commission deposit paid via Webhook', ['commission_id' => $commission->id]);
            } elseif ($commissionType === 'commission_balance' && $commission->isReadyForBalance()) {
                app(\App\Services\CustomCommissionService::class)->recordBalancePaid($commission, $method, $paymentId);
                Log::info('Custom commission balance paid via Webhook', ['commission_id' => $commission->id]);
            }
            return response()->json(['status' => 'success']);
        }
        $status = $sessionData['attributes']['payment_status'] ?? ($sessionData['attributes']['status'] ?? null);
        if ($sessionId && $status === 'paid') {
            $ref = $sessionData['attributes']['metadata']['reference_number'] ?? null;
            $transaction = SubscriptionTransaction::query()
                ->where(function ($q) use ($sessionId, $ref) {
                    if ($sessionId) { $q->where('paymongo_session_id', $sessionId); }
                    if ($ref) { $sessionId ? $q->orWhere('reference_number', $ref) : $q->where('reference_number', $ref); }
                })->first();
            if ($transaction) {
                if ($transaction->status !== SubscriptionTransaction::STATUS_PAID) {
                    app(SubscriptionService::class)->activateSubscription($transaction, $sessionData);
                    Log::info('Subscription marked as paid via Webhook', ['transaction_id' => $transaction->id]);
                }
                return response()->json(['status' => 'success']);
            }
        }
        return response()->json(['status' => 'ignored']);
    }
    private function handlePaymentPaid(array $paymentData): \Illuminate\Http\JsonResponse {
        $order = $this->reconciliationService->handleWebhookPayment($paymentData);
        if ($order) {
            Log::info('Order marked as paid via payment.paid Webhook', ['order_id' => $order->id, 'order_number' => $order->order_number, 'payment_id' => $order->payment_id]);
            return response()->json(['status' => 'success']);
        }
        $sessionId = $paymentData['attributes']['checkout_session_id'] ?? null;
        $ref = $paymentData['attributes']['metadata']['reference_number'] ?? ($paymentData['attributes']['description'] ?? null);
        $transaction = SubscriptionTransaction::query()
            ->where(function ($q) use ($sessionId, $ref) {
                if ($sessionId) { $q->where('paymongo_session_id', $sessionId); }
                if ($ref) { $sessionId ? $q->orWhere('reference_number', $ref) : $q->where('reference_number', $ref); }
            })->first();
        if ($transaction) {
            if ($transaction->status !== SubscriptionTransaction::STATUS_PAID) {
                app(SubscriptionService::class)->activateSubscription($transaction, $paymentData);
                Log::info('Subscription renewed/paid via payment.paid Webhook', ['transaction_id' => $transaction->id]);
            }
            return response()->json(['status' => 'success']);
        }
        $commissionType = $paymentData['attributes']['metadata']['type'] ?? null;
        $commissionId = $paymentData['attributes']['metadata']['commission_id'] ?? null;
        $checkoutSessionId = $paymentData['attributes']['checkout_session_id'] ?? null;
        $commission = null;
        if (in_array($commissionType, ['commission_deposit', 'commission_balance'], true) && $commissionId) {
            $commission = \App\Models\CustomCommission::find($commissionId);
        } elseif ($checkoutSessionId) {
            $commission = \App\Models\CustomCommission::where('paymongo_deposit_session_id', $checkoutSessionId)->orWhere('paymongo_balance_session_id', $checkoutSessionId)->first();
            if ($commission) {
                $commissionType = ($commission->paymongo_deposit_session_id === $checkoutSessionId)
                    ? 'commission_deposit'
                    : 'commission_balance';
            }
        }
        if ($commission) {
            $paymentId = $paymentData['id'] ?? null;
            $method = $paymentData['attributes']['source']['type'] ?? 'PayMongo';
            if ($commission->isCancelled()) {
                Log::error('PayMongo webhook payment.paid received for CANCELLED custom commission', ['commission_id' => $commission->id, 'payment_id' => $paymentId, 'type' => $commissionType]);
                return response()->json(['status' => 'ignored']);
            }
            if ($commissionType === 'commission_deposit' && $commission->isAwaitingDeposit()) {
                app(\App\Services\CustomCommissionService::class)->recordDepositPaid($commission, $method, $paymentId);
                Log::info('Custom commission deposit paid via payment.paid Webhook', ['commission_id' => $commission->id]);
            } elseif ($commissionType === 'commission_balance' && $commission->isReadyForBalance()) {
                app(\App\Services\CustomCommissionService::class)->recordBalancePaid($commission, $method, $paymentId);
                Log::info('Custom commission balance paid via payment.paid Webhook', ['commission_id' => $commission->id]);
            }
            return response()->json(['status' => 'success']);
        }
        return response()->json(['status' => 'ignored']);
    }
    private function handlePaymentFailed(array $failureData): \Illuminate\Http\JsonResponse {
        $sessionId = $failureData['id'] ?? ($failureData['attributes']['checkout_session_id'] ?? null);
        $ref = $failureData['attributes']['reference_number'] ?? ($failureData['attributes']['metadata']['reference_number'] ?? null);
        $transaction = SubscriptionTransaction::query()
            ->where(function ($q) use ($sessionId, $ref) {
                if ($sessionId) { $q->where('paymongo_session_id', $sessionId); }
                if ($ref) { $sessionId ? $q->orWhere('reference_number', $ref) : $q->where('reference_number', $ref); }
            })->first();
        if ($transaction) {
            if ($transaction->status !== SubscriptionTransaction::STATUS_PAID) {
                app(SubscriptionService::class)->failSubscription($transaction, $failureData);
                Log::warning('Subscription marked as failed via Webhook', ['transaction_id' => $transaction->id]);
            }
            return response()->json(['status' => 'success']);
        }
        return response()->json(['status' => 'ignored']);
    }
    private function sendPaymentReceipt(Order $order): void {
        try {
            $order->loadMissing('user');
            $recipientEmail = $order->user?->email;
            if (!empty($recipientEmail)) {
                $mailer = \Illuminate\Support\Facades\Mail::to($recipientEmail);
                $mailable = new \App\Mail\PaymentReceiptMail($order);
                if (app()->environment('production') && config('queue.default') !== 'sync') {
                    $mailer->queue($mailable);
                } else { $mailer->send($mailable); }
            }
        } catch (\Throwable $e) {
            report($e);
            Log::error('Failed to send payment receipt email: ' . $e->getMessage(), ['order_id' => $order->id]);
        }
    }
}
