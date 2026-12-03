<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sends the login OTP by SMS. The driver is config('services.sms.driver'):
 * `log` writes the code to the log (dev/tests), `smsguru` sends it through
 * SMSGuru on the DLT-approved template.
 */
class SmsService
{
    /** @throws RuntimeException when the gateway does not accept the message */
    public function sendOtp(string $phone, string $code): void
    {
        $driver = config('services.sms.driver');

        if ($driver !== 'smsguru') {
            Log::info('OTP issued', ['phone' => $phone, 'code' => $code]);

            return;
        }

        $cfg = config('services.sms.smsguru');

        foreach (['username', 'password', 'entity_id', 'otp_template_id'] as $key) {
            if (blank($cfg[$key] ?? null)) {
                throw new RuntimeException("SMSGuru is not configured: {$key} is missing.");
            }
        }

        $text = str_replace('{code}', $code, $cfg['otp_text']);

        try {
            $response = Http::timeout($cfg['timeout'])->retry(1, 500, throw: false)->get($cfg['url'], [
                'username' => $cfg['username'],
                'password' => $cfg['password'],
                'unicode' => 'false',
                'from' => $cfg['sender'],
                'to' => $phone,
                'dltPrincipalEntityId' => $cfg['entity_id'],
                'dltContentId' => $cfg['otp_template_id'],
                'text' => $text,
            ]);
        } catch (Throwable $e) {
            throw new RuntimeException('SMS gateway unreachable: '.$e->getMessage(), previous: $e);
        }

        $body = trim($response->body());

        if (! $response->successful() || $this->looksLikeError($body)) {
            throw new RuntimeException("SMS gateway refused the message (HTTP {$response->status()}): ".mb_substr($body, 0, 300));
        }

        // Never the code itself: production logs should not hold live OTPs.
        Log::info('OTP SMS sent', ['phone' => $phone, 'gateway' => mb_substr($body, 0, 200)]);
    }

    /** The gateway can answer 200 with an error in the body. */
    private function looksLikeError(string $body): bool
    {
        $json = json_decode($body, true);

        if (is_array($json)) {
            // SMSGuru: {"transactionId":…,"state":"SUBMIT_ACCEPTED","statusCode":200,…}
            if (isset($json['statusCode']) && (int) $json['statusCode'] !== 200) {
                return true;
            }
            if (isset($json['state']) && ! str_contains(strtoupper((string) $json['state']), 'ACCEPTED')) {
                return true;
            }
            $status = strtolower((string) ($json['status'] ?? $json['state'] ?? ''));
            if (in_array($status, ['error', 'failed', 'failure', 'false'], true)) {
                return true;
            }
            if (isset($json['error']) && filled($json['error'])) {
                return true;
            }

            return false;
        }

        return (bool) preg_match('/\b(error|invalid|fail(ed|ure)?|unauthori[sz]ed|insufficient)\b/i', $body);
    }
}
