<?php

namespace Tests\Feature;

use App\Enums\JobPostingStatus;
use App\Models\CandidateProfile;
use App\Models\DeviceToken;
use App\Models\JobPosting;
use App\Models\Organisation;
use App\Models\User;
use App\Services\JobPlanCatalog;
use App\Support\PrivateFiles;
use App\Support\PublicId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Admin list filters (state, city, dates, employer / job seeker), app users
 * per side, the admin adding a company's document, and postings switched
 * off when the employer's plan runs out.
 */
class AdminFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function phones(string $query): array
    {
        return collect($this->getJson("{$this->api}/admin/users?{$query}")->assertOk()->json('data'))
            ->pluck('phone')->sort()->values()->all();
    }

    public function test_accounts_filter_by_side_state_and_city(): void
    {
        $seeker = User::factory()->candidate()->withPhone('9000000001')->create();
        CandidateProfile::factory()->for($seeker)->create(['home_state' => 'Rajasthan', 'home_city' => 'Jaipur']);
        $other = User::factory()->candidate()->withPhone('9000000002')->create();
        CandidateProfile::factory()->for($other)->create(['home_state' => 'Telangana', 'home_city' => 'Hyderabad']);
        $employer = User::factory()->recruiter()->withPhone('9000000003')->create();
        Organisation::factory()->for($employer, 'recruiter')->create(['city' => 'Udaipur']);

        $this->actingAsAdmin();

        $this->assertSame(['9000000001', '9000000003'], $this->phones('region=Rajasthan'));
        $this->assertSame(['9000000001'], $this->phones('region=Rajasthan&role=candidate'));
        $this->assertSame(['9000000003'], $this->phones('region=Rajasthan&role=recruiter'));
        $this->assertSame(['9000000002'], $this->phones('city=Hyderabad'));
        $this->assertSame([], $this->phones('region=Rajasthan&from='.now()->addDay()->toDateString()));
    }

    public function test_app_users_are_counted_per_side(): void
    {
        $seeker = User::factory()->candidate()->create();
        $employer = User::factory()->recruiter()->create();
        User::factory()->candidate()->create();
        DeviceToken::create(['user_id' => $seeker->id, 'token' => 'tok-1', 'platform' => 'android']);
        DeviceToken::create(['user_id' => $employer->id, 'token' => 'tok-2', 'platform' => 'ios']);

        $this->actingAsAdmin();

        $this->getJson("{$this->api}/admin/users/app-stats")->assertOk()
            ->assertJsonPath('data.candidate.accounts', 2)
            ->assertJsonPath('data.candidate.on_app', 1)
            ->assertJsonPath('data.candidate.android', 1)
            ->assertJsonPath('data.recruiter.on_app', 1)
            ->assertJsonPath('data.recruiter.ios', 1);
        $this->assertCount(1, $this->getJson("{$this->api}/admin/users?on_app=0")->json('data'));
    }

    public function test_jobs_and_companies_filter_by_place(): void
    {
        JobPosting::factory()->create(['title' => 'Jaipur nurse', 'state' => 'Rajasthan', 'city' => 'Jaipur']);
        JobPosting::factory()->create(['title' => 'Pune nurse', 'state' => 'Maharashtra', 'city' => 'Pune']);
        Organisation::factory()->create(['name' => 'Udaipur Care', 'city' => 'Udaipur']);

        $this->actingAsAdmin();

        $this->getJson("{$this->api}/admin/jobs?region=Rajasthan")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Jaipur nurse');
        $names = collect($this->getJson("{$this->api}/admin/organisations?region=Rajasthan")->json('data'))->pluck('name');
        $this->assertContains('Udaipur Care', $names);
        $this->assertCount(2, $names); // and the Jaipur job's company
        $this->assertSame(1, collect($this->getJson("{$this->api}/admin/jobs/stages?region=Maharashtra")->json('data.stages'))->sum('count'));
    }

    public function test_admin_can_add_the_company_document(): void
    {
        Storage::fake(PrivateFiles::DISK);
        $org = Organisation::factory()->create(['document_path' => null, 'verified' => false]);
        $this->actingAsAdmin();

        $this->post("{$this->api}/admin/organisations/".PublicId::encode('org', $org->id).'/document', [
            'file' => UploadedFile::fake()->create('gst.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.document_name', 'gst.pdf');

        $org->refresh();
        $this->assertTrue($org->hasDocument());
        Storage::disk(PrivateFiles::DISK)->assertExists($org->document_path);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'organisation.document']);

        // ...and can then verify it.
        $this->postJson("{$this->api}/admin/organisations/".PublicId::encode('org', $org->id).'/verify')->assertOk();
    }

    public function test_a_plan_posting_goes_inactive_when_the_plan_ends_unless_renewed(): void
    {
        $employer = User::factory()->recruiter()->create();
        $credit = $this->onEmployerPlan($employer);
        $job = JobPosting::factory()->forRecruiter($employer)->create([
            'job_credit_id' => $credit->id, 'plan_tier' => JobPlanCatalog::MONTHLY,
            'reviewed_at' => now()->subDays(5), 'expires_at' => now()->addDays(30),
        ]);

        // Still running: nothing happens.
        $this->assertSame(0, JobPosting::expireOverdue());

        // Ran out.
        $credit->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->artisan('postings:expire-overdue')->assertSuccessful();
        $this->assertSame(JobPostingStatus::Expired, $job->fresh()->posting_status);
        $this->assertFalse($job->fresh()->isPubliclyVisible());

        // An admin switches it back on: it stays on, off the plan's clock.
        $this->actingAsAdmin();
        $this->patchJson("{$this->api}/admin/jobs/".PublicId::encode('j', $job->id).'/status', ['status' => 'active'])->assertOk();
        $this->assertSame(0, JobPosting::expireOverdue());
        $this->assertSame(JobPostingStatus::Active, $job->fresh()->posting_status);
    }

    public function test_a_renewed_plan_keeps_its_postings_live(): void
    {
        $employer = User::factory()->recruiter()->create();
        $first = $this->onEmployerPlan($employer);
        $job = JobPosting::factory()->forRecruiter($employer)->create([
            'job_credit_id' => $first->id, 'plan_tier' => JobPlanCatalog::MONTHLY, 'reviewed_at' => now()->subDays(20),
        ]);
        $first->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->onEmployerPlan($employer); // renewed

        $this->assertSame(0, JobPosting::expireOverdue());
        $this->assertSame(JobPostingStatus::Active, $job->fresh()->posting_status);
    }

    public function test_a_deactivated_job_leaves_the_seekers_saved_list(): void
    {
        $job = JobPosting::factory()->create();
        $seeker = $this->actingAsCandidate();
        $seeker->savedJobs()->create(['job_posting_id' => $job->id]);
        $this->assertCount(1, $this->getJson("{$this->api}/candidate/saved-jobs")->assertOk()->json('data'));

        $this->actingAsAdmin();
        $this->patchJson("{$this->api}/admin/jobs/".PublicId::encode('j', $job->id).'/status', ['status' => 'paused'])->assertOk();

        Sanctum::actingAs($seeker);
        $this->assertCount(0, $this->getJson("{$this->api}/candidate/saved-jobs")->assertOk()->json('data'));
        $this->getJson("{$this->api}/jobs")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_admin_can_ask_companies_for_their_document(): void
    {
        $a = Organisation::factory()->create(['name' => 'Alpha Care', 'city' => 'Jaipur', 'document_path' => null, 'verified' => false]);
        $b = Organisation::factory()->create(['name' => 'Beta Care', 'city' => 'Pune', 'document_path' => null, 'verified' => false]);
        $done = Organisation::factory()->create(['document_path' => 'organisations/x.pdf', 'verified' => false]);
        $this->actingAsAdmin();

        // Picked: only those still without a document.
        $this->postJson("{$this->api}/admin/organisations/remind-documents", [
            'ids' => [PublicId::encode('org', $a->id), PublicId::encode('org', $done->id)],
            'message' => 'Hi {company}, please upload your GST certificate.',
        ])->assertOk()->assertJsonPath('data.sent', 1);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $a->user_id, 'text' => 'Hi Alpha Care, please upload your GST certificate.']);
        $this->assertNotNull($a->fresh()->document_reminded_at);

        // All in the list's filters: Rajasthan only reaches Alpha.
        $this->postJson("{$this->api}/admin/organisations/remind-documents?region=Rajasthan", ['all' => true])
            ->assertOk()->assertJsonPath('data.sent', 1);
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $b->user_id]);

        // All: Alpha and Beta.
        $this->postJson("{$this->api}/admin/organisations/remind-documents", ['all' => true])->assertJsonPath('data.sent', 2);
        $this->postJson("{$this->api}/admin/organisations/remind-documents", ['ids' => []])->assertStatus(422);
    }

    public function test_an_employer_row_is_named_after_its_company_and_a_new_account_has_no_name(): void
    {
        $employer = User::factory()->recruiter()->withPhone('9000000011')->create(['name' => null]);
        Organisation::factory()->for($employer, 'recruiter')->create(['name' => 'Asha Clinic']);
        User::factory()->candidate()->withPhone('9000000012')->create(['name' => null]);
        $this->actingAsAdmin();

        $rows = collect($this->getJson("{$this->api}/admin/users")->assertOk()->json('data'))->keyBy('phone');
        $this->assertSame('Asha Clinic', $rows['9000000011']['name']);
        $this->assertNull($rows['9000000012']['name']);
    }
}
