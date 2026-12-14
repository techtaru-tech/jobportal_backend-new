<?php

namespace Tests\Feature;

use App\Models\JobCredit;
use App\Models\JobPosting;
use App\Models\Organisation;
use App\Models\PaymentOrder;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\PublicId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Admin → Plans & pricing: any number of plans per side, each with its own
 * price, days and on/off switch; buyers keep what they bought.
 */
class DynamicPlansTest extends TestCase
{
    use RefreshDatabase;

    private function addPlan(array $fields): Plan
    {
        $this->actingAsAdmin();
        $code = $this->postJson("{$this->api}/admin/plans/items", $fields)->assertCreated()
            ->json('data.plans.'.$fields['audience']);

        return Plan::where('name', $fields['name'])->firstOrFail();
    }

    public function test_admin_adds_an_employer_plan_and_employers_are_offered_both(): void
    {
        $starter = $this->addPlan(['audience' => 'recruiter', 'name' => 'Starter', 'price' => 499, 'days' => 15, 'job_posts' => 3, 'is_popular' => true]);

        $this->assertSame('recruiter_plan_'.$starter->id, $starter->code);
        $this->assertFalse(Plan::where('code', 'recruiter_monthly')->first()->is_popular); // one badge per side

        $this->actingAsRecruiter();
        $data = $this->getJson("{$this->api}/recruiter/job-plans")->assertOk()->json('data');
        $this->assertSame(['recruiter_monthly', $starter->code], array_column($data['tiers'], 'id'));
        $this->assertSame(49900, $data['prices'][$starter->code]['district']['1']['price_paise']);
        $this->assertContains('3 job posts for 15 days', $data['tiers'][1]['features']);
        $this->assertCount(2, $data['plans']);
        $this->assertSame('Starter', $data['plan']['name']); // the popular one
    }

    public function test_admin_reorders_plans_and_employers_see_the_new_order(): void
    {
        $starter = $this->addPlan(['audience' => 'recruiter', 'name' => 'Starter', 'price' => 499, 'days' => 15, 'job_posts' => 3]);
        $monthly = Plan::where('code', 'recruiter_monthly')->firstOrFail();

        // Starter first.
        $this->putJson("{$this->api}/admin/plans/order", ['audience' => 'recruiter', 'ids' => [$starter->id, $monthly->id]])
            ->assertOk()
            ->assertJsonPath('data.plans.recruiter.0.name', 'Starter');

        // A list missing a plan, or a plan of the other side, is refused.
        $this->putJson("{$this->api}/admin/plans/order", ['audience' => 'recruiter', 'ids' => [$starter->id]])->assertStatus(422);
        $seeker = Plan::where('audience', 'jobSeeker')->firstOrFail();
        $this->putJson("{$this->api}/admin/plans/order", ['audience' => 'recruiter', 'ids' => [$starter->id, $seeker->id]])->assertStatus(422);

        $this->actingAsRecruiter();
        $tiers = $this->getJson("{$this->api}/recruiter/job-plans")->assertOk()->json('data.tiers');
        $this->assertSame([$starter->code, 'recruiter_monthly'], array_column($tiers, 'id'));

        // An admin without plan rights cannot reorder.
        $this->actingAsAdmin('viewer');
        $this->putJson("{$this->api}/admin/plans/order", ['audience' => 'recruiter', 'ids' => [$monthly->id, $starter->id]])->assertForbidden();
    }

    public function test_buying_a_limited_plan_gives_its_posts_for_its_days(): void
    {
        $this->setPlan('recruiter_free_jobs', 0);
        $starter = $this->addPlan(['audience' => 'recruiter', 'name' => 'Starter', 'price' => 499, 'days' => 15, 'job_posts' => 3]);

        $recruiter = $this->actingAsRecruiter();
        $org = Organisation::factory()->for($recruiter, 'recruiter')->verified()->create();
        $job = JobPosting::factory()->forRecruiter($recruiter)->create(['organisation_id' => $org->id, 'posting_status' => 'draft']);

        $order = $this->postJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $job->id).'/orders', [
            'tier' => $starter->code, 'reach' => 'district', 'quantity' => 1, 'method' => 'upi',
        ])->assertOk()->json('data.order');
        $this->assertSame(49900, $order['amount_paise']);
        $this->postJson("{$this->api}/payments/orders/{$order['id']}/confirm")->assertOk();

        $credit = JobCredit::where('tier', $starter->code)->firstOrFail();
        $this->assertSame(3, $credit->total);
        $this->assertSame(1, $credit->used);
        $this->assertEqualsWithDelta(now()->addDays(15)->timestamp, $credit->expires_at->timestamp, 5);
        $this->assertSame($starter->code, Subscription::where('user_id', $recruiter->id)->first()->plan_id);
        $this->assertSame('Starter plan · 3 job posts', PaymentOrder::findOrFail($order['id'])->planName());
    }

    public function test_a_switched_off_plan_is_not_sold_but_its_buyers_keep_it(): void
    {
        $this->addPlan(['audience' => 'jobSeeker', 'name' => 'Pro Max', 'price' => 199, 'days' => 60, 'includes_resume' => true]);
        $promax = Plan::where('name', 'Pro Max')->first();

        // Bought while on sale.
        $seeker = $this->actingAsCandidate();
        $order = $this->postJson("{$this->api}/payments/orders", ['audience' => 'jobSeeker', 'plan_id' => $promax->code, 'method' => 'upi'])
            ->assertOk()->json('data.order');
        $this->postJson("{$this->api}/payments/orders/{$order['id']}/confirm")->assertOk();
        $sub = Subscription::where('user_id', $seeker->id)->first();
        $this->assertEqualsWithDelta(now()->addDays(60)->timestamp, $sub->expires_at->timestamp, 5);

        // Switched off.
        $this->actingAsAdmin();
        $this->patchJson("{$this->api}/admin/plans/items/{$promax->id}", ['is_active' => false])->assertOk()
            ->assertJsonPath('message', 'Pro Max is no longer sold. Whoever has it keeps it until it ends.');

        $other = $this->actingAsCandidate();
        $ids = collect($this->getJson("{$this->api}/subscription")->json('data.plans.jobSeeker'))->pluck('id');
        $this->assertNotContains($promax->code, $ids);
        $this->postJson("{$this->api}/payments/orders", ['audience' => 'jobSeeker', 'plan_id' => $promax->code, 'method' => 'upi'])
            ->assertStatus(422);

        Sanctum::actingAs($seeker);
        $this->getJson("{$this->api}/subscription")->assertOk()
            ->assertJsonPath('data.active.jobSeeker.plan_id', $promax->code);
    }

    public function test_a_switched_off_employer_plan_cannot_be_bought(): void
    {
        $starter = $this->addPlan(['audience' => 'recruiter', 'name' => 'Starter', 'price' => 499, 'days' => 15, 'is_active' => false]);
        $this->assertFalse($starter->is_active);

        $this->actingAsRecruiter();
        $ids = array_column($this->getJson("{$this->api}/recruiter/job-plans")->json('data.tiers'), 'id');
        $this->assertNotContains($starter->code, $ids);
    }

    public function test_the_last_plan_on_sale_stays_on_and_a_sold_plan_is_kept(): void
    {
        $monthly = Plan::where('code', 'recruiter_monthly')->first();
        $this->actingAsAdmin();

        $this->patchJson("{$this->api}/admin/plans/items/{$monthly->id}", ['is_active' => false])->assertStatus(422);
        $this->deleteJson("{$this->api}/admin/plans/items/{$monthly->id}")->assertStatus(422);

        $spare = $this->addPlan(['audience' => 'recruiter', 'name' => 'Spare', 'price' => 10, 'days' => 5]);
        $this->deleteJson("{$this->api}/admin/plans/items/{$spare->id}")->assertOk();
        $this->assertDatabaseMissing('plans', ['id' => $spare->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'plans.delete']);

        // Sold once: kept for the records, switched off instead.
        $sold = $this->addPlan(['audience' => 'recruiter', 'name' => 'Sold', 'price' => 10, 'days' => 5]);
        PaymentOrder::create([
            'user_id' => \App\Models\User::factory()->recruiter()->create()->id, 'audience' => 'recruiter', 'plan_id' => 'job_plan',
            'meta' => ['tier' => $sold->code], 'amount_paise' => 1000, 'currency' => 'INR', 'method' => 'upi', 'status' => 'paid',
        ]);
        $this->deleteJson("{$this->api}/admin/plans/items/{$sold->id}")->assertStatus(422);
        $this->getJson("{$this->api}/admin/plans")->assertJsonPath('data.plans.recruiter.1.sold', 1);
    }

    public function test_older_monthly_credits_still_read_as_the_first_plan(): void
    {
        $recruiter = $this->actingAsRecruiter();
        JobCredit::create(['user_id' => $recruiter->id, 'tier' => 'monthly', 'reach' => 'district', 'total' => 1_000_000, 'used' => 0, 'expires_at' => now()->addDays(5)]);

        $credit = collect($this->getJson("{$this->api}/recruiter/job-plans")->json('data.credits'))->firstWhere('tier', 'monthly');
        $this->assertTrue($credit['unlimited']);
        $this->assertStringStartsWith('Monthly plan · unlimited job posts', $credit['label']);
    }
}
