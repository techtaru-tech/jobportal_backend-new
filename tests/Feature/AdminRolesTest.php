<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_role_reaches_only_its_own_sections(): void
    {
        $this->actingAsAdmin('moderator');

        $this->getJson("{$this->api}/admin/jobs")->assertOk();
        $this->getJson("{$this->api}/admin/payments")->assertForbidden()
            ->assertJsonPath('message', 'Your role does not allow this. Ask a super admin for access.');
        $this->getJson("{$this->api}/admin/team/admins")->assertForbidden();
        $this->postJson("{$this->api}/admin/content/faqs", ['question' => 'Q?', 'answer' => 'A'])->assertForbidden();
    }

    public function test_view_only_section_cannot_be_changed(): void
    {
        $this->actingAsAdmin('moderator');

        $this->getJson("{$this->api}/admin/applications")->assertOk();
        $this->patchJson("{$this->api}/admin/applications/MC-1/status", ['status' => 'rejected', 'reason' => 'x'])->assertForbidden();
    }

    public function test_viewer_reads_but_never_writes(): void
    {
        $this->actingAsAdmin('viewer');

        $this->getJson("{$this->api}/admin/content/pages")->assertOk();
        $this->postJson("{$this->api}/admin/content/faqs", ['question' => 'Q?', 'answer' => 'A'])->assertForbidden();
        $this->getJson("{$this->api}/admin/team/admins")->assertForbidden();
    }

    public function test_me_lists_permissions(): void
    {
        $this->actingAsAdmin('manager');

        $this->getJson("{$this->api}/admin/auth/me")->assertOk()
            ->assertJsonPath('data.admin.role', 'manager')
            ->assertJsonPath('data.admin.is_super_admin', false)
            ->assertJsonFragment(['billing.refund'])
            ->assertJsonMissing(['team.view']);
    }

    public function test_legacy_admin_role_is_super_admin(): void
    {
        $this->actingAsAdmin('admin');

        $this->getJson("{$this->api}/admin/team/admins")->assertOk();
    }

    public function test_super_admin_adds_an_admin_who_can_sign_in_with_that_role(): void
    {
        $this->actingAsAdmin();

        $this->postJson("{$this->api}/admin/team/admins", [
            'name' => 'Riya', 'email' => 'Riya@Inthes.test', 'password' => 'secret123', 'role' => 'moderator',
        ])->assertCreated();

        $this->postJson("{$this->api}/admin/auth/login", ['email' => 'riya@inthes.test', 'password' => 'secret123'])
            ->assertOk()->assertJsonPath('data.admin.role', 'moderator');
    }

    public function test_weak_password_and_unknown_role_are_refused(): void
    {
        $this->actingAsAdmin();

        $this->postJson("{$this->api}/admin/team/admins", [
            'name' => 'X', 'email' => 'x@inthes.test', 'password' => 'short', 'role' => 'nope',
        ])->assertStatus(422)->assertJsonValidationErrors(['password', 'role']);
    }

    public function test_custom_role_grants_exactly_what_it_lists(): void
    {
        $this->actingAsAdmin();

        $key = $this->postJson("{$this->api}/admin/team/roles", [
            'name' => 'Payments desk', 'permissions' => ['billing.manage', 'bogus.perm'],
        ])->assertStatus(422)->json(); // unknown permission refused

        $key = $this->postJson("{$this->api}/admin/team/roles", [
            'name' => 'Payments desk', 'permissions' => ['billing.refund'],
        ])->assertCreated()->json('data.key');

        $this->assertSame(['billing.refund', 'billing.view'], AdminRole::where('key', $key)->first()->permissions);

        $desk = Admin::create(['name' => 'D', 'email' => 'd@inthes.test', 'password' => 'secret123', 'role' => $key, 'is_active' => true]);
        Sanctum::actingAs($desk, [Admin::ABILITY]);

        $this->getJson("{$this->api}/admin/payments")->assertOk();
        $this->getJson("{$this->api}/admin/jobs")->assertForbidden();
        // refund, but not prices
        $this->putJson("{$this->api}/admin/plans", [])->assertForbidden();
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $role = AdminRole::create(['key' => 'desk', 'name' => 'Desk', 'permissions' => ['jobs.view']]);
        Admin::create(['name' => 'D', 'email' => 'd@inthes.test', 'password' => 'secret123', 'role' => 'desk', 'is_active' => true]);

        $this->deleteJson("{$this->api}/admin/team/roles/{$role->id}")->assertStatus(422);
    }

    public function test_nobody_can_lock_themselves_out(): void
    {
        $me = $this->actingAsAdmin();

        $this->patchJson("{$this->api}/admin/team/admins/{$me->id}", ['role' => 'viewer'])->assertStatus(422);
        $this->patchJson("{$this->api}/admin/team/admins/{$me->id}", ['is_active' => false])->assertStatus(422);
        $this->deleteJson("{$this->api}/admin/team/admins/{$me->id}")->assertStatus(422);
    }

    public function test_the_last_super_admin_cannot_be_demoted(): void
    {
        $this->actingAsAdmin('manager');
        $only = Admin::create(['name' => 'S', 'email' => 's@inthes.test', 'password' => 'secret123', 'role' => 'super_admin', 'is_active' => true]);
        // a manager has no team access at all
        $this->patchJson("{$this->api}/admin/team/admins/{$only->id}", ['role' => 'viewer'])->assertForbidden();

        $other = $this->actingAsAdmin();
        $only->update(['is_active' => false]);
        $this->patchJson("{$this->api}/admin/team/admins/{$other->id}", ['name' => 'Still me'])->assertOk();

        $third = Admin::create(['name' => 'T', 'email' => 't@inthes.test', 'password' => 'secret123', 'role' => 'super_admin', 'is_active' => true]);
        $this->patchJson("{$this->api}/admin/team/admins/{$third->id}", ['role' => 'viewer'])->assertOk();
    }

    public function test_changing_a_role_signs_that_admin_out(): void
    {
        $this->actingAsAdmin();
        $target = Admin::create(['name' => 'T', 'email' => 't@inthes.test', 'password' => 'secret123', 'role' => 'moderator', 'is_active' => true]);
        $target->createToken('x', [Admin::ABILITY]);

        $this->patchJson("{$this->api}/admin/team/admins/{$target->id}", ['role' => 'viewer'])->assertOk();

        $this->assertSame(0, $target->tokens()->count());
    }

    public function test_admin_changes_own_password(): void
    {
        $admin = Admin::create(['name' => 'A', 'email' => 'a@inthes.test', 'password' => 'secret123', 'role' => 'viewer', 'is_active' => true]);
        $token = $this->postJson("{$this->api}/admin/auth/login", ['email' => 'a@inthes.test', 'password' => 'secret123'])->json('data.token');

        $this->withToken($token)->postJson("{$this->api}/admin/auth/password", [
            'current_password' => 'wrong-one1', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertStatus(422);

        $this->withToken($token)->postJson("{$this->api}/admin/auth/password", [
            'current_password' => 'secret123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertOk();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('newpass123', $admin->fresh()->password));
    }

    public function test_the_default_roles_are_editable_rows(): void
    {
        $this->actingAsAdmin();

        $roles = collect($this->getJson("{$this->api}/admin/team/roles")->assertOk()->json('data.roles'));
        $this->assertTrue($roles->firstWhere('key', 'super_admin')['locked']);
        $moderator = $roles->firstWhere('key', 'moderator');
        $this->assertFalse($moderator['locked']);

        // Take approving away from moderators: it applies at once.
        $this->patchJson("{$this->api}/admin/team/roles/{$moderator['id']}", [
            'name' => 'Moderator', 'permissions' => ['jobs.view', 'organisations.verify'],
        ])->assertOk();

        $this->actingAsAdmin('moderator');
        $this->postJson("{$this->api}/admin/jobs/j_1/approve")->assertForbidden();
        $this->getJson("{$this->api}/admin/organisations")->assertOk();
    }

    public function test_a_fine_grained_permission_allows_only_its_action(): void
    {
        $this->actingAsAdmin();
        $key = $this->postJson("{$this->api}/admin/team/roles", [
            'name' => 'Approver', 'permissions' => ['jobs.approve'],
        ])->assertCreated()->json('data.key');

        $approver = Admin::create(['name' => 'A', 'email' => 'ap@inthes.test', 'password' => 'secret123', 'role' => $key, 'is_active' => true]);
        Sanctum::actingAs($approver, [Admin::ABILITY]);

        $this->getJson("{$this->api}/admin/jobs")->assertOk(); // approve implies view
        $this->patchJson("{$this->api}/admin/jobs/j_1/expiry", ['expires_at' => now()->addWeek()->toDateString()])->assertForbidden();
    }

    public function test_a_non_super_admin_with_team_access_cannot_climb(): void
    {
        $this->actingAsAdmin();
        $key = $this->postJson("{$this->api}/admin/team/roles", [
            'name' => 'Team lead', 'permissions' => ['team.manage', 'jobs.view'],
        ])->assertCreated()->json('data.key');
        $lead = Admin::create(['name' => 'L', 'email' => 'lead@inthes.test', 'password' => 'secret123', 'role' => $key, 'is_active' => true]);
        $super = Admin::create(['name' => 'S', 'email' => 'super2@inthes.test', 'password' => 'secret123', 'role' => 'super_admin', 'is_active' => true]);
        Sanctum::actingAs($lead, [Admin::ABILITY]);

        $this->postJson("{$this->api}/admin/team/admins", [
            'name' => 'X', 'email' => 'x@inthes.test', 'password' => 'secret123', 'role' => 'super_admin',
        ])->assertStatus(422)->assertJsonValidationErrors('role');
        $this->postJson("{$this->api}/admin/team/roles", [
            'name' => 'Rich', 'permissions' => ['billing.refund'],
        ])->assertStatus(422)->assertJsonValidationErrors('permissions');
        $this->patchJson("{$this->api}/admin/team/admins/{$super->id}", ['is_active' => false])->assertStatus(422);
        $roleId = \App\Models\AdminRole::where('key', $key)->value('id');
        $this->patchJson("{$this->api}/admin/team/roles/{$roleId}", ['name' => 'Team lead', 'permissions' => ['jobs.view']])
            ->assertStatus(422);

        $this->postJson("{$this->api}/admin/team/admins", [
            'name' => 'Y', 'email' => 'y@inthes.test', 'password' => 'secret123', 'role' => 'viewer',
        ])->assertStatus(422); // viewer can see more than the lead
    }
}
