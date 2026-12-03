<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OtpSmsTest extends TestCase
{
    use RefreshDatabase;


    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.sms.driver', 'smsguru');
        config()->set('services.sms.smsguru', array_merge(config('services.sms.smsguru'), [
            'username' => 'u', 'password' => 'p', 'entity_id' => 'E1', 'otp_template_id' => 'T1',
        ]));
    }

    public function test_otp_is_sent_on_the_dlt_template(): void
    {
        Http::fake(['msg.smsguruonline.com/*' => Http::response('{"transactionId":1,"state":"SUBMIT_ACCEPTED","statusCode":200}')]);

        $this->postJson("{$this->api}/auth/otp/send", ['phone' => '9876543210', 'role' => 'candidate'])->assertOk();

        Http::assertSent(function (Request $r) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);

            return $q['to'] === '9876543210'
                && $q['from'] === 'INTHS'
                && $q['dltPrincipalEntityId'] === 'E1'
                && $q['dltContentId'] === 'T1'
                && preg_match("/^Dear User,\nYour login OTP is \d{6}\nPlease do not share this OTP with anyone\nINTHES BIOTECH$/", $q['text']) === 1;
        });
    }

    public function test_a_gateway_failure_is_a_503_and_does_not_use_up_the_send_limit(): void
    {
        Http::fake(['*' => Http::response('Invalid credentials', 200)]);

        foreach (range(1, 4) as $_) {
            $this->postJson("{$this->api}/auth/otp/send", ['phone' => '9876543210', 'role' => 'candidate'])
                ->assertStatus(503)
                ->assertJsonPath('message', "We couldn't send the code right now. Please try again in a minute.");
        }

        $this->assertDatabaseCount('otp_verifications', 0);
    }

    public function test_log_driver_sends_nothing(): void
    {
        config()->set('services.sms.driver', 'log');
        Http::fake();

        $this->postJson("{$this->api}/auth/otp/send", ['phone' => '9876543210', 'role' => 'candidate'])->assertOk();

        Http::assertNothingSent();
    }
}
