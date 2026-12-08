<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OtpRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_right_code_still_works_after_a_wrong_one(): void
    {
        config()->set('options.otp.expose_code_in_response', true);

        $send = $this->postJson("{$this->api}/auth/otp/send", ['phone' => '9876543210', 'role' => 'candidate'])->assertOk();
        $id = $send->json('data.verification_id');
        $code = $send->json('data.code');
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->postJson("{$this->api}/auth/otp/verify", ['phone' => '9876543210', 'otp' => $wrong, 'verification_id' => $id, 'role' => 'candidate'])
            ->assertStatus(422);

        $this->postJson("{$this->api}/auth/otp/verify", ['phone' => '9876543210', 'otp' => $code, 'verification_id' => $id, 'role' => 'candidate'])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);
    }
}
