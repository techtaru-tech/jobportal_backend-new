<?php

namespace Tests\Feature;

use App\Enums\JobPostingStatus;
use App\Enums\PaymentStatus;
use App\Models\JobPosting;
use App\Models\Organisation;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Support\PublicId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A QR paid on a phone while the website's payment window closed: the browser
 * never confirms, so the order is settled by asking Razorpay — from the page
 * (sync) or by the 5-minute schedule (payments:reconcile) — and the job is
 * posted as if the browser had confirmed.
 */
class PaymentReconcileTest extends TestCase
{
    use RefreshDatabase;

    private User $employer;

    private JobPosting $job;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'plans.payment_gateway' => 'razorpay',
            'services.razorpay.key_id' => 'rzp_test_abc',
            'services.razorpay.key_secret' => 'secret',
        ]);
        $this->setPlan('recruiter_free_jobs', 0);
        $this->employer = $this->actingAsRecruiter();
        $org = Organisation::factory()->for($this->employer, 'recruiter')->verified()->create(['name' => 'Alpha Clinic']);
        $this->job = JobPosting::factory()->forRecruiter($this->employer)->create([
            'organisation_id' => $org->id, 'organisation' => $org->name, 'posting_status' => JobPostingStatus::Draft->value,
        ]);
    }

    /** Opens the job's order twice (a retry), as Razorpay orders RZ1 then RZ2. */
    private function openOrderTwice(): PaymentOrder
    {
        $path = "{$this->api}/recruiter/jobs/".PublicId::encode('j', $this->job->id).'/orders';
        $body = ['tier' => 'recruiter_monthly', 'reach' => 'district', 'quantity' => 1, 'method' => 'upi'];

        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_RZ1'])]);
        $this->postJson($path, $body)->assertOk();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_RZ2'])]);
        $id = $this->postJson($path, $body)->assertOk()->json('data.order.id');
        Http::swap(new \Illuminate\Http\Client\Factory());

        return PaymentOrder::findOrFail($id);
    }

    /** The QR was paid on the FIRST Razorpay order, before the retry. */
    private function fakeQrPaidOnFirstOrder(PaymentOrder $order): void
    {
        $paid = ['id' => 'pay_QR12345', 'order_id' => 'order_RZ1', 'amount' => $order->amount_paise, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'];
        Http::fake([
            'api.razorpay.com/v1/orders/order_RZ2/payments' => Http::response(['items' => []]),
            'api.razorpay.com/v1/orders/order_RZ1/payments' => Http::response(['items' => [$paid]]),
            'api.razorpay.com/v1/orders/order_RZ1' => Http::response(['id' => 'order_RZ1', 'notes' => ['payment_order_id' => (string) $order->id]]),
            'api.razorpay.com/v1/payments/pay_QR12345' => Http::response($paid),
        ]);
    }

    public function test_sync_settles_a_qr_payment_the_browser_never_reported_and_posts_the_job(): void
    {
        $order = $this->openOrderTwice();
        $this->assertSame(['order_RZ1', 'order_RZ2'], $order->meta['razorpay_order_ids']);
        $this->fakeQrPaidOnFirstOrder($order);

        $this->postJson("{$this->api}/payments/orders/{$order->id}/sync")
            ->assertOk()
            ->assertJsonPath('data.order.status', 'paid')
            ->assertJsonPath('data.order.gateway_ref', 'pay_QR12345');

        $this->assertNotSame(JobPostingStatus::Draft, $this->job->fresh()->posting_status);
        $this->assertTrue($this->job->fresh()->hasPlanSlot());
    }

    public function test_the_schedule_settles_it_with_nobody_on_the_page(): void
    {
        $order = $this->openOrderTwice();
        $this->fakeQrPaidOnFirstOrder($order);

        $this->artisan('payments:reconcile')->expectsOutput('Settled 1 order(s).')->assertSuccessful();

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->status);
        $this->assertNotSame(JobPostingStatus::Draft, $this->job->fresh()->posting_status);

        // Running again changes nothing.
        $this->artisan('payments:reconcile')->expectsOutput('Settled 0 order(s).');
    }

    public function test_an_unpaid_order_stays_open_and_someone_elses_order_is_hidden(): void
    {
        $order = $this->openOrderTwice();
        Http::fake(['api.razorpay.com/v1/orders/*/payments' => Http::response(['items' => [
            ['id' => 'pay_FAILED1', 'order_id' => 'order_RZ2', 'amount' => $order->amount_paise, 'status' => 'failed'],
        ]])]);

        $this->postJson("{$this->api}/payments/orders/{$order->id}/sync")
            ->assertOk()->assertJsonPath('data.order.status', 'created');
        $this->assertSame(JobPostingStatus::Draft, $this->job->fresh()->posting_status);

        $this->actingAsRecruiter();
        $this->postJson("{$this->api}/payments/orders/{$order->id}/sync")->assertNotFound();
    }
}
