<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\OtpVerification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * OTP issue + verify (§2). The code goes out by SMS through SmsService
 * (SMSGuru in production, the log in dev — see config/services.php `sms`).
 */
class OtpService
{
    public function __construct(private readonly SmsService $sms) {}

    /**
     * @return array{verification: OtpVerification, code: string}
     */
    public function send(string $phone, UserRole $role, ?string $ip = null): array
    {
        $review = $this->isReviewPhone($phone);

        if (! $review) {
            $this->assertWithinRateLimit($phone);
        }

        $code = $review ? (string) config('options.otp.review_code') : $this->generateCode();

        $verification = OtpVerification::create([
            'verification_id' => 'vf_'.Str::lower(Str::random(6)),
            'phone' => $phone,
            // Recorded for audit only. It used to be part of the lookup and
            // of the rate-limit key, which stopped meaning anything once one
            // phone became one account — and let a caller take two runs at the
            // send limit just by alternating the value.
            'role' => $role->value,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(config('options.otp.ttl_minutes')),
            'ip_address' => $ip,
        ]);

        if ($review) {
            // The store reviewer's number: the code is fixed and known, and
            // there is no phone at the other end to text.
            return ['verification' => $verification, 'code' => $code];
        }

        try {
            $this->sms->sendOtp($phone, $code);
        } catch (Throwable $e) {
            // A code nobody received must not count against the send limit.
            $verification->delete();
            Log::error('OTP SMS failed', ['phone' => $phone, 'error' => $e->getMessage()]);

            throw new HttpException(503, "We couldn't send the code right now. Please try again in a minute.");
        }

        return ['verification' => $verification, 'code' => $code];
    }

    /**
     * Consumes the OTP, or throws a 422 with an end-user-safe message.
     */
    public function verify(string $verificationId, string $phone, UserRole $role, string $code): OtpVerification
    {
        // Not matched on role: the code was issued to a phone, and the app can
        // legitimately have switched tabs between requesting and entering it.
        $verification = OtpVerification::where('verification_id', $verificationId)
            ->where('phone', $phone)
            ->first();

        // Any code sent to this phone that is still good is accepted, not
        // only the latest. A resend (or a double tap on Send) issues a second
        // code; an SMS that arrives late then carried the *first* code, and
        // typing it in was refused as "incorrect or expired" — so a right
        // code read as wrong.
        $candidates = OtpVerification::where('phone', $phone)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->limit(5)
            ->get()
            ->filter(fn (OtpVerification $v) => $v->isUsable());

        foreach ($candidates as $candidate) {
            if ($this->matches($candidate, $code)) {
                $candidate->forceFill(['consumed_at' => now()])->save();
                // The others were for the same sign-in: spent with it.
                OtpVerification::where('phone', $phone)->whereNull('consumed_at')
                    ->whereKeyNot($candidate->id)->update(['consumed_at' => now()]);

                return $candidate;
            }
        }

        // Wrong: count it against the code being entered, and say which
        // problem it is — a typo needs retyping, an expired code a resend.
        $verification?->increment('attempts');

        $message = match (true) {
            $candidates->isEmpty() && $verification !== null && $verification->isExpired() => 'This code has expired. Tap Resend to get a new one.',
            $candidates->isEmpty() => 'This code can no longer be used. Tap Resend to get a new one.',
            default => 'Incorrect code. Please check the SMS and try again.',
        };

        throw ValidationException::withMessages(['otp' => [$message]])->status(422);
    }

    private function matches(OtpVerification $verification, string $code): bool
    {
        $debugCode = config('options.otp.debug_code');

        if (filled($debugCode) && hash_equals((string) $debugCode, $code)) {
            return true;
        }

        return Hash::check($code, $verification->code_hash);
    }

    /** The App Store / Play Store review number (config options.otp.review_phone). */
    private function isReviewPhone(string $phone): bool
    {
        $review = (string) config('options.otp.review_phone');

        return $review !== '' && (string) config('options.otp.review_code') !== '' && hash_equals($review, $phone);
    }

    /** 3 sends per phone per 10 minutes → 429 with a friendly message (§2.1). */
    private function assertWithinRateLimit(string $phone): void
    {
        $recent = OtpVerification::where('phone', $phone)
            ->where('created_at', '>=', now()->subMinutes(config('options.otp.send_window_minutes')))
            ->count();

        if ($recent >= config('options.otp.max_sends')) {
            throw new TooManyRequestsHttpException(
                null,
                'Too many attempts, try again in a few minutes.',
            );
        }
    }

    private function generateCode(): string
    {
        $length = (int) config('options.otp.length');

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }
}
