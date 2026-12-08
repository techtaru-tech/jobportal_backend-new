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
            ->assertJsonFragment(['billing.manage'])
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
            'name' => 'Payments desk', 'permissions' => ['billing.manage'],
        ])->assertCreated()->json('data.key');

        $this->assertSame(['billing.manage', 'billing.view'], AdminRole::where('key', $key)->first()->permissions);

        $desk = Admin::create(['name' => 'D', 'email' => 'd@inthes.test', 'password' => 'secret123', 'role' => $key, 'is_active' => true]);
        Sanctum::actingAs($desk, [Admin::ABILITY]);

        $this->getJson("{$this->api}/admin/payments")->assertOk();
        $this->getJson("{$this->api}/admin/jobs")->assertForbidden();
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
}
