<?php

namespace Tests\Feature;

use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** The fixed App Store / Play Store review login: 9999999999 + 123456. */
class OtpReviewLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '9999999999';

    private function login(string $role, string $otp = '123456')
    {
        $id = $this->postJson("{$this->api}/auth/otp/send", ['phone' => self::PHONE, 'role' => $role])
            ->assertOk()->json('data.verification_id');

        return $this->postJson("{$this->api}/auth/otp/verify", [
            'phone' => self::PHONE, 'otp' => $otp, 'verification_id' => $id, 'role' => $role,
        ]);
    }

    public function test_the_review_number_signs_in_with_the_fixed_code_as_either_role(): void
    {
        $this->mock(SmsService::class, fn ($m) => $m->shouldNotReceive('sendOtp'));

        $this->login('candidate')->assertOk()->assertJsonStructure(['data' => ['token']]);
        $this->login('recruiter')->assertOk()->assertJsonPath('data.user.role', 'recruiter');
    }

    public function test_the_review_number_has_no_send_limit_and_a_wrong_code_is_refused(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson("{$this->api}/auth/otp/send", ['phone' => self::PHONE, 'role' => 'candidate'])->assertOk();
        }

        $this->login('candidate', '000000')->assertStatus(422);
    }

    public function test_the_fixed_code_does_not_open_any_other_number(): void
    {
        $this->mock(SmsService::class, fn ($m) => $m->shouldReceive('sendOtp')->once());

        $id = $this->postJson("{$this->api}/auth/otp/send", ['phone' => '9876543210', 'role' => 'candidate'])
            ->assertOk()->json('data.verification_id');

        $this->postJson("{$this->api}/auth/otp/verify", [
            'phone' => '9876543210', 'otp' => '123456', 'verification_id' => $id, 'role' => 'candidate',
        ])->assertStatus(422);
    }

    public function test_an_empty_review_number_turns_it_off(): void
    {
        config()->set('options.otp.review_phone', '');

        $this->login('candidate')->assertStatus(422);
    }
}
