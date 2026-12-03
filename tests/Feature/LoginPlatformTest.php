<?php

namespace Tests\Feature;

use App\Models\OtpVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LoginPlatformTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(string $phone, string $role, array $headers): void
    {
        $v = OtpVerification::create([
            'verification_id' => 'vf_'.substr(md5($phone.$role), 0, 6),
            'phone' => $phone, 'role' => $role,
            'code_hash' => \Illuminate\Support\Facades\Hash::make('482913'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $this->postJson("{$this->api}/auth/otp/verify", [
            'phone' => $phone, 'otp' => '482913', 'verification_id' => $v->verification_id, 'role' => $role,
        ], $headers)->assertOk();
    }

    public function test_sign_ins_are_recorded_by_platform(): void
    {
        $this->signIn('9876500001', 'candidate', ['X-Client-Platform' => 'android']);
        $this->signIn('9876500002', 'recruiter', ['X-Client-Platform' => 'ios']);
        $this->signIn('9876500003', 'candidate', ['X-Client-Platform' => 'web']);
        $this->signIn('9876500004', 'candidate', ['User-Agent' => 'Dart/3.5 (dart:io)']);

        $this->assertSame(
            ['android' => 2, 'ios' => 1, 'web' => 1],
            DB::table('login_events')->selectRaw('platform, count(*) n')->groupBy('platform')->orderBy('platform')->pluck('n', 'platform')->map(fn ($n) => (int) $n)->all(),
        );
    }

    public function test_the_dashboard_counts_platforms_per_side(): void
    {
        $this->signIn('9876500001', 'candidate', ['X-Client-Platform' => 'android']);
        $this->signIn('9876500002', 'recruiter', ['X-Client-Platform' => 'ios']);
        $this->signIn('9876500003', 'candidate', ['X-Client-Platform' => 'web']);

        $this->actingAsAdmin();
        $logins = $this->getJson("{$this->api}/admin/dashboard")->assertOk()->json('data.logins');

        $this->assertSame(['android' => 1, 'ios' => 1, 'web' => 1], $logins['all']['users']);
        $this->assertSame(['android' => 0, 'ios' => 1, 'web' => 0], $logins['recruiter']['users']);
        $this->assertSame(['android' => 1, 'ios' => 0, 'web' => 1], $logins['candidate']['signups']);
        $this->assertSame(1, array_sum(array_column($logins['all']['series'], 'ios')));
    }
}
