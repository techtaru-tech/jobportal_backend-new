<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin → Plan subscribers: Free counts every account without a paid plan running. */
class PlanSubscriberCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_counts_accounts_without_a_running_paid_plan(): void
    {
        $paid = User::factory()->candidate()->create();
        User::factory()->candidate()->count(2)->create();
        $lapsed = User::factory()->candidate()->create();
        User::factory()->recruiter()->create();
        Subscription::create(['user_id' => $paid->id, 'audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'started_at' => now(), 'expires_at' => now()->addDays(10)]);
        Subscription::create(['user_id' => $lapsed->id, 'audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'started_at' => now()->subDays(40), 'expires_at' => now()->subDays(10)]);

        $this->actingAsAdmin();
        $seeker = collect($this->getJson("{$this->api}/admin/subscriptions/plans")->assertOk()->json('data.audiences.jobSeeker'))->keyBy('id');
        $recruiter = collect($this->getJson("{$this->api}/admin/subscriptions/plans")->json('data.audiences.recruiter'))->keyBy('id');

        $this->assertSame(1, $seeker['seeker_pro']['subscribers']);
        $this->assertSame(3, $seeker['seeker_free']['subscribers']); // two never paid + one lapsed
        $this->assertSame(1, $recruiter['recruiter_free']['subscribers']);
    }
}
