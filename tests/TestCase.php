<?php

namespace Tests;

use App\Models\Admin;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected string $api = '/api/v1';

    /**
     * Signs in as an admin-panel operator.
     *
     * The `admin` ability is passed explicitly because [EnsureIsAdmin] checks
     * for it — `Sanctum::actingAs` defaults to `['*']`, which would let this
     * helper pass a check that a real admin token has to satisfy properly.
     *
     * `$role` of `'viewer'` produces a read-only operator, for asserting that
     * writes are refused.
     */
    protected function actingAsAdmin(string $role = 'super_admin'): Admin
    {
        $admin = Admin::create([
            'name' => 'Test Operator',
            'email' => $role.'-'.uniqid().'@inthes.test',
            'password' => 'secret-password',
            'role' => $role,
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin, [Admin::ABILITY]);

        return $admin;
    }

    /** Signs in as a candidate and returns them, creating a profile if needed. */
    protected function actingAsCandidate(array $profile = []): User
    {
        $user = User::factory()->candidate()->create();

        CandidateProfile::factory()->for($user)->create($profile);

        Sanctum::actingAs($user->fresh());

        return $user->fresh();
    }

    protected function actingAsRecruiter(): User
    {
        $user = User::factory()->recruiter()->create();

        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * Drops the guard's resolved-user cache.
     *
     * A real client gets a fresh container per request, so a revoked token stops
     * working immediately. In-process the auth manager survives between calls
     * and would keep serving the cached user, hiding that.
     */
    protected function forgetResolvedUser(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** Admin → Plans & pricing, set for one test. */
    protected function setPlan(string $name, int|string|bool $value): void
    {
        // The one-plan-per-side keys now live on each side's first plan row.
        $planColumn = [
            'recruiter_plan_name' => [\App\Services\PlanSettings::RECRUITER_PAID, 'name'],
            'recruiter_price_paise' => [\App\Services\PlanSettings::RECRUITER_PAID, 'price_paise'],
            'recruiter_days' => [\App\Services\PlanSettings::RECRUITER_PAID, 'days'],
            'seeker_plan_name' => [\App\Services\PlanSettings::SEEKER_PAID, 'name'],
            'seeker_price_paise' => [\App\Services\PlanSettings::SEEKER_PAID, 'price_paise'],
            'seeker_days' => [\App\Services\PlanSettings::SEEKER_PAID, 'days'],
            'seeker_includes_resume' => [\App\Services\PlanSettings::SEEKER_PAID, 'includes_resume'],
        ][$name] ?? null;
        if ($planColumn !== null) {
            \App\Models\Plan::where('code', $planColumn[0])->update([$planColumn[1] => $value]);

            return;
        }

        \App\Models\AppSetting::put(
            \App\Services\PlanSettings::key($name),
            is_bool($value) ? ($value ? '1' : '0') : (string) $value,
        );
    }

    /** For tests about something other than the apply limit. */
    protected function withUnlimitedFreeApplications(): void
    {
        $this->setPlan('seeker_free_applications', 100000);
    }

    /** The employer plan, running: unlimited job posts. */
    protected function onEmployerPlan(User $recruiter): \App\Models\JobCredit
    {
        return app(\App\Services\JobPlanCatalog::class)->grantMonthly($recruiter, null);
    }
}
