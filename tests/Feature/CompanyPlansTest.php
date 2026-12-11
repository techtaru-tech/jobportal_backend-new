<?php

namespace Tests\Feature;

use App\Enums\JobPostingStatus;
use App\Models\JobCredit;
use App\Models\JobPosting;
use App\Models\Organisation;
use App\Models\User;
use App\Support\PublicId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Employer plans are per company: a plan bought for one company posts only
 * that company's jobs, so two companies need two plans.
 */
class CompanyPlansTest extends TestCase
{
    use RefreshDatabase;

    private User $employer;

    private Organisation $alpha;

    private Organisation $beta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setPlan('recruiter_free_jobs', 0);
        $this->employer = $this->actingAsRecruiter();
        $this->alpha = Organisation::factory()->for($this->employer, 'recruiter')->verified()->create(['name' => 'Alpha Clinic']);
        $this->beta = Organisation::factory()->for($this->employer, 'recruiter')->verified()->create(['name' => 'Beta Labs']);
    }

    private function draft(Organisation $org): JobPosting
    {
        return JobPosting::factory()->forRecruiter($this->employer)->create([
            'organisation_id' => $org->id, 'organisation' => $org->name, 'posting_status' => JobPostingStatus::Draft->value,
        ]);
    }

    private function payFor(JobPosting $job): void
    {
        $order = $this->postJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $job->id).'/orders', [
            'tier' => 'recruiter_monthly', 'reach' => 'district', 'quantity' => 1, 'method' => 'upi',
        ])->assertOk()->json('data.order');
        $this->postJson("{$this->api}/payments/orders/{$order['id']}/confirm")->assertOk();
    }

    public function test_a_plan_posts_only_its_own_companys_jobs(): void
    {
        config(['job_plans.auto_approve_verified_paid' => true]); // these test the opt-in automation
        $this->payFor($this->draft($this->alpha));
        $this->assertSame($this->alpha->id, JobCredit::where('tier', 'recruiter_monthly')->first()->organisation_id);

        // Another Alpha job: covered, no payment.
        $this->postJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $this->draft($this->alpha)->id).'/use-credit')->assertOk();

        // A Beta job: not covered — Beta needs its own plan.
        $betaJob = $this->draft($this->beta);
        $this->postJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $betaJob->id).'/use-credit')
            ->assertStatus(422)
            ->assertJsonPath('errors.plan.0', fn ($m) => str_contains($m, 'Beta Labs has no plan running'));
        $this->assertSame([], $this->getJson("{$this->api}/recruiter/job-plans?job_id=".PublicId::encode('j', $betaJob->id))->json('data.credits'));

        $this->payFor($betaJob);
        $this->assertSame(JobPostingStatus::Active, $betaJob->fresh()->posting_status);
        $this->assertSame(2, JobCredit::where('tier', 'recruiter_monthly')->count());

        $companies = collect($this->getJson("{$this->api}/recruiter/job-plans")->json('data.companies'))->keyBy('name');
        $this->assertNotNull($companies['Alpha Clinic']['active_plan']);
        $this->assertNotNull($companies['Beta Labs']['active_plan']);
    }

    public function test_from_the_plans_page_the_company_must_be_chosen(): void
    {
        $this->postJson("{$this->api}/payments/orders", ['audience' => 'recruiter', 'plan_id' => 'recruiter_monthly', 'method' => 'upi'])
            ->assertStatus(422)->assertJsonValidationErrors('organisation_id');

        $order = $this->postJson("{$this->api}/payments/orders", [
            'audience' => 'recruiter', 'plan_id' => 'recruiter_monthly', 'method' => 'upi',
            'organisation_id' => PublicId::encode('org', $this->beta->id),
        ])->assertOk()->json('data.order');
        $this->assertSame('Beta Labs', $order['organisation']);
        $this->postJson("{$this->api}/payments/orders/{$order['id']}/confirm")->assertOk();

        $this->assertSame($this->beta->id, JobCredit::where('tier', 'recruiter_monthly')->first()->organisation_id);
    }

    public function test_a_plan_from_before_covers_every_company(): void
    {
        JobCredit::create(['user_id' => $this->employer->id, 'tier' => 'monthly', 'reach' => 'district', 'total' => 1_000_000, 'used' => 0, 'expires_at' => now()->addDays(5)]);

        $this->postJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $this->draft($this->alpha)->id).'/use-credit')->assertOk();
        $this->postJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $this->draft($this->beta)->id).'/use-credit')->assertOk();
    }

    public function test_when_one_companys_plan_ends_only_its_jobs_go_inactive(): void
    {
        config(['job_plans.auto_approve_verified_paid' => true]); // these test the opt-in automation
        $alphaJob = $this->draft($this->alpha);
        $betaJob = $this->draft($this->beta);
        $this->payFor($alphaJob);
        $this->payFor($betaJob);
        JobPosting::whereKey([$alphaJob->id, $betaJob->id])->update(['reviewed_at' => now()->subDays(3)]);

        JobCredit::where('organisation_id', $this->alpha->id)->update(['expires_at' => now()->subMinute()]);
        JobPosting::expireOverdue();

        $this->assertSame(JobPostingStatus::Expired, $alphaJob->fresh()->posting_status);
        $this->assertSame(JobPostingStatus::Active, $betaJob->fresh()->posting_status);
    }

    public function test_a_job_paid_on_one_companys_plan_cannot_move_to_another(): void
    {
        $job = $this->draft($this->alpha);
        $this->payFor($job);

        $this->patchJson("{$this->api}/recruiter/jobs/".PublicId::encode('j', $job->id), [
            'organisation_id' => PublicId::encode('org', $this->beta->id),
        ])->assertStatus(422)->assertJsonValidationErrors('organisation_id');
    }
}
