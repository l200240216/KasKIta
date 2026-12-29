<?php

namespace App\Services\Qris;

use App\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

final class MidtransSandboxClient
{
    private const BASE = 'https://api.sandbox.midtrans.com';

    public function isSandboxDatabase(): bool
    {
        $db = DB::connection();
        return (app()->environment('testing') && $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:')
            || (app()->environment('local') && $db->getDriverName() === 'mysql' && $db->getDatabaseName() === 'kaskita_qris_sandbox');
    }

    /** UI is hidden unless the same safety checks used by the API pass. No provider request here. */
    public function available(): bool
    {
        return config('qris.enabled') === true && $this->isSandboxDatabase()
            && config('qris.environment') === 'sandbox' && config('qris.base_url') === self::BASE
            && is_string(config('qris.server_key')) && trim(config('qris.server_key')) !== '';
    }

    public static function isSandboxQrUrl(mixed $url): bool
    {
        return is_string($url) && preg_match('#^https://api\.sandbox\.midtrans\.com/v[24]/qris/[A-Za-z0-9_-]{1,100}/qr-code$#D',$url) === 1;
    }

    public function ensureEnabled(): void
    {
        abort_unless(config('qris.enabled') === true, 404);
        abort_unless($this->available(), 503, 'Konfigurasi QRIS Sandbox belum siap.');
    }

    private function request(): PendingRequest
    {
        $this->ensureEnabled();
        return Http::withBasicAuth(config('qris.server_key'), '')
            ->acceptJson()->asJson()->connectTimeout(5)->timeout(12)->withoutRedirecting();
    }

    private function safeResponse(Response $response): ?array
    {
        if ($response->successful()) {
            $json = $response->json();
            return is_array($json) ? $json : null;
        }
        // Never treat an HTTP error as an authenticated success payload.
        // Preserve only numeric status metadata; no raw body or auth header.
        $apiCode = $response->json('status_code');
        return [
            '_http_status'=>$response->status(),
            '_api_status'=>is_int($apiCode) || is_string($apiCode) ? $apiCode : null,
        ];
    }

    public function charge(PaymentAttempt $attempt): ?array
    {
        try {
            $response = $this->request()->post(self::BASE.'/v2/charge', [
                'payment_type' => 'qris',
                'transaction_details' => [
                    'order_id' => $attempt->order_id,
                    'gross_amount' => $attempt->amount,
                ],
                'qris' => ['acquirer' => 'gopay'],
            ]);
            return $this->safeResponse($response);
        } catch (ConnectionException) {
            // No automatic retry, no raw response or credentials logged.
            return null;
        }
    }

    public function status(PaymentAttempt $attempt): ?array
    {
        try {
            $response = $this->request()->get(self::BASE.'/v2/'.rawurlencode($attempt->order_id).'/status');
            return $this->safeResponse($response);
        } catch (ConnectionException) {
            return null;
        }
    }
}
