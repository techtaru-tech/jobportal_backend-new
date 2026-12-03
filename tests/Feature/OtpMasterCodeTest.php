<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The testing "master OTP" never works outside local / testing. */
class OtpMasterCodeTest extends TestCase
{
    public function test_the_master_code_is_off_in_production(): void
    {
        $read = function (string $env): array {
            putenv("APP_ENV={$env}");
            putenv('OTP_DEBUG_CODE=123456');
            putenv('OTP_EXPOSE_CODE=true');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $env;
            $_ENV['OTP_DEBUG_CODE'] = $_SERVER['OTP_DEBUG_CODE'] = '123456';
            $_ENV['OTP_EXPOSE_CODE'] = $_SERVER['OTP_EXPOSE_CODE'] = 'true';
            $otp = (require base_path('config/options.php'))['otp'];

            return [$otp['debug_code'], $otp['expose_code_in_response']];
        };

        try {
            $this->assertSame([null, false], $read('production'));
            $this->assertSame(['123456', true], $read('local'));
        } finally {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
            foreach (['OTP_DEBUG_CODE', 'OTP_EXPOSE_CODE'] as $k) {
                putenv($k.'=');
                $_ENV[$k] = $_SERVER[$k] = '';
            }
        }
    }
}
