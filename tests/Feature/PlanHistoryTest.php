<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\PaymentOrder;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Plan history: each payment keeps the plan as it was sold (price, name,
 * period), and a refund returns exactly what that payment was — never the
 * plan's price today.
 */
class PlanHistoryTest extends TestCase
{
    use RefreshDatabase;

    /** A job seeker buys Pro at ₹1 (test gateway), then the price goes up. */
    private function boughtAtOneRupee(): array
    {
        $this->setPlan('seeker_price_paise', 100);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $order = $this->postJson("{$this->api}/payments/orders", [
            'audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'method' => 'upi',
        ])->assertOk()->json('data.order');
        $this->postJson("{$this->api}/payments/orders/{$order['id']}/confirm")->assertOk();

        $this->setPlan('seeker_price_paise', 199900);
        $this->setPlan('seeker_plan_name', 'Pro Max');

        return [$user, PaymentOrder::findOrFail($order['id'])];
    }

    public function test_the_order_keeps_the_price_name_and_period_it_was_bought_at(): void
    {
        [, $order] = $this->boughtAtOneRupee();

        $this->assertSame(100, $order->amount_paise);
        $this->assertSame('Pro', $order->planName());
        $this->assertSame(30, $order->meta['plan_days']);
        $this->assertNotNull($order->meta['period_start']);
        $this->assertNotNull($order->meta['period_end']);
    }

    public function test_admin_subscribers_show_what_was_paid_and_the_history(): void
    {
        [$user] = $this->boughtAtOneRupee();
        $this->actingAsAdmin();

        $row = collect($this->getJson("{$this->api}/admin/subscriptions")->assertOk()->json('data'))
            ->firstWhere('user.phone', $user->phone);

        $this->assertSame('₹1', $row['paid_label']);
        $this->assertCount(1, $row['history']);
        $this->assertSame('₹1', $row['history'][0]['amount_label']);
        $this->assertSame('Pro', $row['history'][0]['plan_name']);
        $this->assertTrue($row['history'][0]['refundable']);
    }

    public function test_admin_refund_returns_the_amount_paid_and_ends_the_plan(): void
    {
        [$user, $order] = $this->boughtAtOneRupee();
        $this->actingAsAdmin();

        $this->postJson("{$this->api}/admin/payments/{$order->id}/refund", ['reason' => 'Asked for it'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded')
            ->assertJsonPath('data.amount_label', '₹1');

        $order->refresh();
        $this->assertSame(PaymentStatus::Refunded, $order->status);
        $this->assertSame(100, $order->meta['refunded_paise']);
        $this->assertFalse(Subscription::where('user_id', $user->id)->first()->isActive());

        // Twice is refused, not charged back again.
        $this->postJson("{$this->api}/admin/payments/{$order->id}/refund")->assertStatus(422);
    }

    public function test_a_razorpay_refund_asks_for_exactly_the_amount_paid(): void
    {
        config([
            'services.razorpay.key_id' => 'rzp_live_SERVERKEY1',
            'services.razorpay.key_secret' => 'serversecret12345',
        ]);
        $user = User::factory()->create();
        Subscription::create(['user_id' => $user->id, 'audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'started_at' => now(), 'expires_at' => now()->addDays(30)]);
        $order = PaymentOrder::create([
            'user_id' => $user->id, 'audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'amount_paise' => 100,
            'currency' => 'INR', 'method' => 'upi', 'status' => PaymentStatus::Paid, 'gateway' => 'razorpay',
            'gateway_ref' => 'pay_ONERUPEE01', 'paid_at' => now(),
        ]);
        $this->setPlan('seeker_price_paise', 199900);

        Http::fake(['api.razorpay.com/v1/payments/pay_ONERUPEE01/refund' => Http::response(['id' => 'rfnd_ABC123', 'status' => 'processed'])]);
        $this->actingAsAdmin();

        $this->postJson("{$this->api}/admin/payments/{$order->id}/refund")->assertOk()
            ->assertJsonPath('data.refund_id', 'rfnd_ABC123');

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/payments/pay_ONERUPEE01/refund') && $req['amount'] === 100);
        $this->assertSame(PaymentStatus::Refunded, $order->refresh()->status);
    }

    public function test_a_refused_razorpay_refund_leaves_the_order_paid(): void
    {
        config([
            'services.razorpay.key_id' => 'rzp_live_SERVERKEY1',
            'services.razorpay.key_secret' => 'serversecret12345',
        ]);
        $user = User::factory()->create();
        $order = PaymentOrder::create([
            'user_id' => $user->id, 'audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'amount_paise' => 100,
            'currency' => 'INR', 'method' => 'upi', 'status' => PaymentStatus::Paid, 'gateway' => 'razorpay',
            'gateway_ref' => 'pay_ONERUPEE02', 'paid_at' => now(),
        ]);
        Http::fake(['*' => Http::response(['error' => ['description' => 'The payment has been fully refunded already']], 400)]);
        $this->actingAsAdmin();

        $this->postJson("{$this->api}/admin/payments/{$order->id}/refund")->assertStatus(422);
        $this->assertSame(PaymentStatus::Paid, $order->refresh()->status);
    }
}
