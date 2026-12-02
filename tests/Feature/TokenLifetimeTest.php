<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** A sign-in lasts a year, not 30 days. */
class TokenLifetimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_app_sign_in_token_lasts_a_year(): void
    {
        $user = User::factory()->candidate()->create();
        $plain = $user->createToken('app', ['*'], now()->addDays(config('options.token_ttl_days')))->plainTextToken;
        $token = PersonalAccessToken::findToken($plain);

        $this->assertSame(365, config('options.token_ttl_days'));
        $this->assertEqualsWithDelta(now()->addDays(365)->timestamp, $token->expires_at->timestamp, 5);

        // Still signed in 200 days later.
        $this->travel(200)->days();
        $this->getJson("{$this->api}/subscription", ['Authorization' => 'Bearer '.$plain])->assertOk();
    }
}
