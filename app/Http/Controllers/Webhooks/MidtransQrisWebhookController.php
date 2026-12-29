<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\PaymentAttempt;
use App\Services\Qris\MidtransSandboxClient;
use App\Services\Qris\QrisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

final class MidtransQrisWebhookController extends Controller
{
    private const MAX_BODY = 16384;

    public function __invoke(Request $request, MidtransSandboxClient $client, QrisService $qris): JsonResponse
    {
        if (config('qris.webhook_enabled') !== true || config('qris.enabled') !== true) {
            return $this->reply('disabled', 404);
        }
        // Separate secret for notification signatures; never fall back to the API key.
        $secret = config('qris.signature_secret_key');
        $merchant = config('qris.merchant_id');
        if (! $client->available() || ! is_string($secret) || trim($secret) === ''
            || ! is_string($merchant) || trim($merchant) === '') {
            return $this->reply('not_ready', 503);
        }
        if (! $request->isJson()) {
            return $this->reply('invalid_content_type', 415);
        }
        $body = $request->getContent();
        if (strlen($body) > self::MAX_BODY) {
            return $this->reply('body_too_large', 413);
        }
        try {
            // Use raw JSON so whitespace normalization or float conversion cannot
            // change a signed gross_amount. Midtrans documents these as strings.
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->reply('invalid_payload', 400);
        }
        if (! is_array($data)) {
            return $this->reply('invalid_payload', 400);
        }
        $order = $data['order_id'] ?? null;
        $code = $data['status_code'] ?? null;
        $amount = $data['gross_amount'] ?? null;
        $signature = $data['signature_key'] ?? null;
        if (! is_string($order) || strlen($order) < 1 || strlen($order) > 100
            || ! is_string($code) || ! preg_match('/^[0-9]{3}$/D', $code)
            || ! is_string($amount) || ! preg_match('/^[0-9]{1,20}(?:\.[0-9]{1,2})?$/D', $amount)
            || ! is_string($signature) || ! preg_match('/^[a-fA-F0-9]{128}$/D', $signature)) {
            return $this->reply('invalid_payload', 400);
        }
        $expected = hash('sha512', $order.$code.$amount.$secret);
        if (! hash_equals($expected, strtolower($signature))) {
            return $this->reply('invalid_signature', 401);
        }

        // A configured merchant account may receive notices for other products.
        // Acknowledge those without provider requests or database mutations.
        if (! preg_match('/^KSK-SBX-[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $order)) {
            return $this->reply('ignored');
        }

        try {
            $attempt = PaymentAttempt::query()->where('order_id', $order)
                ->where('provider', 'midtrans')->where('environment', 'sandbox')->first();
            if (! $attempt || $attempt->order_id !== $order) {
                return $this->reply('ignored');
            }

            // Disregard transaction_status, transaction_id, and amount from
            // notification content. Only an authenticated Status API response
            // is allowed to drive the existing identity/amount/settlement checks.
            if ($qris->syncNotification($attempt, $code) === null) {
                return $this->reply('retry_later', 503);
            }
            return $this->reply('received');
        } catch (Throwable $e) {
            // Deliberately never log payloads, credentials, signatures or raw
            // provider messages. Do not expose exceptions over the public relay.
            Log::warning('QRIS webhook processing failed', ['exception_type' => get_class($e)]);
            return $this->reply('retry_later', 503);
        }
    }

    private function reply(string $status, int $http = 200): JsonResponse
    {
        return response()->json(['status' => $status], $http)
            ->header('Cache-Control', 'no-store')->header('X-Kaskita-Webhook', 'sandbox-v2');
    }
}
