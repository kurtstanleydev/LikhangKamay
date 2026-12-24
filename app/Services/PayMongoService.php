<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
class PayMongoService {
    protected $baseUrl = 'https://api.paymongo.com/v1';
    protected $secretKey;
    public function __construct() { $this->secretKey = config('services.paymongo.secret_key'); }
    protected function httpClient(): \Illuminate\Http\Client\PendingRequest {
        $timeout = (int) config('services.paymongo.timeout', 6);
        $connectTimeout = (int) config('services.paymongo.connect_timeout', 2);
        return Http::withHeaders(['Authorization' => 'Basic ' . base64_encode($this->secretKey), 'Content-Type' => 'application/json', 'Accept' => 'application/json'])->connectTimeout($connectTimeout)->timeout($timeout);
    }
    public function createCheckoutSession(array $data) {
        $response = $this->httpClient()->post("{$this->baseUrl}/checkout_sessions", [
            'data' => ['attributes' => $data]
        ]);
        if ($response->failed()) { throw new \Exception('PayMongo Error: ' . $response->body()); }
        return $response->json('data');
    }
    public function retrieveCheckoutSession($sessionId) {
        $response = $this->httpClient()->get("{$this->baseUrl}/checkout_sessions/{$sessionId}", ['include' => 'payments']);
        if ($response->failed()) { throw new \Exception('PayMongo Error: ' . $response->body()); }
        return $response->json('data');
    }
    public function createRefund(string $paymentId, int $amountInCents, string $reason = 'requested_by_customer', ?string $notes = null): ?array {
        if (empty($this->secretKey) || empty($paymentId)) { return null; }
        $payload = ['amount' => $amountInCents, 'payment_id' => $paymentId, 'reason' => $reason];
        if ($notes) { $payload['notes'] = $notes; }
        $response = $this->httpClient()->post("{$this->baseUrl}/refunds", [
            'data' => ['attributes' => $payload]
        ]);
        if ($response->failed()) {
            \Illuminate\Support\Facades\Log::warning('PayMongo Refund Error: ' . $response->body(), ['payment_id' => $paymentId, 'amount' => $amountInCents]);
            return null;
        }
        return $response->json('data');
    }
}
