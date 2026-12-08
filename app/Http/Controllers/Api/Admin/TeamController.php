<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\ApiController;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\AdminAuditor;
use App\Support\AdminPermissions;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * The admin team: who can sign in to the panel, and with which role.
 *
 *  GET    /admin/team/admins          list (team.view)
 *  POST   /admin/team/admins          add an admin with a password (team.manage)
 *  PATCH  /admin/team/admins/{id}     name, email, role, active, new password
 *  DELETE /admin/team/admins/{id}
 *  GET    /admin/team/roles           presets + custom roles + permission catalogue
 *  POST   /admin/team/roles           add a custom role
 *  PATCH  /admin/team/roles/{id}      edit a custom role
 *  DELETE /admin/team/roles/{id}      only when nobody has it
 *
 * Guard rails: nobody can lock themselves out (change their own role,
 * deactivate or delete themselves), and the last active super admin cannot
 * be removed or demoted. A changed role, password or deactivation signs that
 * admin out everywhere, so it takes effect at once.
 */
class TeamController extends ApiController
{
    public function __construct(private readonly AdminAuditor $auditor) {}

    public function admins(): JsonResponse
    {
        $roles = $this->roleNames();

        return ApiResponse::data(
            Admin::orderBy('name')->get()->map(fn (Admin $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'email' => $a->email,
                'role' => $a->roleKey(),
                'role_name' => $roles[$a->roleKey()] ?? $a->roleKey(),
                'is_active' => (bool) $a->is_active,
                'last_login_at' => $a->last_login_at?->toIso8601String(),
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()
        );
    }

    public function storeAdmin(Request $request): JsonResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('admins', 'email')],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'role' => ['required', 'string', Rule::in($this->roleKeys())],
        ]);

        $admin = Admin::create([
            'name' => $v['name'],
            'email' => Str::lower($v['email']),
            'password' => $v['password'],
            'role' => $v['role'],
            'is_active' => true,
        ]);

        $this->auditor->log('admin.create', "Added admin {$admin->email} as {$v['role']}", 'Admin', (string) $admin->id);

        return ApiResponse::data(['id' => $admin->id], 'Admin added.', 201);
    }

    public function updateAdmin(Request $request, Admin $admin): JsonResponse
    {
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'max:150', Rule::unique('admins', 'email')->ignore($admin->id)],
            'password' => ['sometimes', 'nullable', 'string', Password::min(8)->letters()->numbers()],
            'role' => ['sometimes', 'string', Rule::in($this->roleKeys())],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $me = $request->user();
        $isSelf = $me->id === $admin->id;

        if ($isSelf && isset($v['role']) && $v['role'] !== $admin->roleKey()) {
            $this->fail('role', 'You cannot change your own role.');
        }
        if ($isSelf && array_key_exists('is_active', $v) && ! $v['is_active']) {
            $this->fail('is_active', 'You cannot deactivate your own account.');
        }

        $losesSuper = $admin->isSuperAdmin() && (
            (isset($v['role']) && $v['role'] !== AdminPermissions::SUPER_ADMIN)
            || (array_key_exists('is_active', $v) && ! $v['is_active'])
        );
        if ($losesSuper && $this->activeSuperAdmins() <= 1) {
            $this->fail('role', 'This is the last active super admin. Make someone else super admin first.');
        }

        $before = ['name' => $admin->name, 'email' => $admin->email, 'role' => $admin->roleKey(), 'is_active' => (bool) $admin->is_active];

        $fill = array_intersect_key($v, array_flip(['name', 'role', 'is_active']));
        if (isset($v['email'])) {
            $fill['email'] = Str::lower($v['email']);
        }
        $passwordChanged = filled($v['password'] ?? null);
        if ($passwordChanged) {
            $fill['password'] = $v['password'];
        }

        $admin->fill($fill)->save();

        $after = ['name' => $admin->name, 'email' => $admin->email, 'role' => $admin->roleKey(), 'is_active' => (bool) $admin->is_active];
        $changes = AdminAuditor::diff($before, $after);
        if ($passwordChanged) {
            $changes['password'] = ['from' => null, 'to' => '(changed)'];
        }

        // Role, password or access changed: old sessions must not keep the old powers.
        if (! $isSelf && (isset($changes['role']) || isset($changes['is_active']) || $passwordChanged)) {
            $admin->tokens()->delete();
        }

        if ($changes) {
            $this->auditor->log('admin.update', "Updated admin {$admin->email}", 'Admin', (string) $admin->id, $changes);
        }

        return ApiResponse::message('Saved.');
    }

    public function destroyAdmin(Request $request, Admin $admin): JsonResponse
    {
        if ($request->user()->id === $admin->id) {
            $this->fail('admin', 'You cannot delete your own account.');
        }
        if ($admin->isSuperAdmin() && $admin->is_active && $this->activeSuperAdmins() <= 1) {
            $this->fail('admin', 'This is the last active super admin.');
        }

        $admin->tokens()->delete();
        $email = $admin->email;
        $admin->delete();

        $this->auditor->log('admin.delete', "Removed admin {$email}", 'Admin', (string) $admin->id);

        return ApiResponse::message('Admin removed.');
    }

    public function roles(): JsonResponse
    {
        $counts = Admin::query()->selectRaw('role, count(*) as n')->groupBy('role')->pluck('n', 'role');
        $count = fn (string $key) => (int) ($counts[$key] ?? 0)
            + ($key === AdminPermissions::SUPER_ADMIN ? (int) ($counts['admin'] ?? 0) : 0);

        $roles = [];
        foreach (AdminPermissions::PRESETS as $key => $preset) {
            $roles[] = [
                'id' => null,
                'key' => $key,
                'name' => $preset['name'],
                'description' => $preset['description'],
                'permissions' => $preset['permissions'] === ['*'] ? ['*'] : AdminPermissions::normalise($preset['permissions']),
                'preset' => true,
                'admins' => $count($key),
            ];
        }
        foreach (AdminRole::orderBy('name')->get() as $role) {
            $roles[] = [
                'id' => $role->id,
                'key' => $role->key,
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => AdminPermissions::normalise($role->permissions ?? []),
                'preset' => false,
                'admins' => $count($role->key),
            ];
        }

        return ApiResponse::data([
            'roles' => $roles,
            'sections' => AdminPermissions::catalogue(),
        ]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        $v = $this->validateRole($request);

        $key = Str::slug($v['name'], '_') ?: 'role';
        $base = Str::limit($key, 34, '');
        $i = 1;
        while (isset(AdminPermissions::PRESETS[$key]) || isset(AdminPermissions::LEGACY_ALIASES[$key]) || AdminRole::where('key', $key)->exists()) {
            $key = $base.'_'.(++$i);
        }

        $role = AdminRole::create([
            'key' => $key,
            'name' => $v['name'],
            'description' => $v['description'] ?? null,
            'permissions' => AdminPermissions::normalise($v['permissions']),
        ]);

        $this->auditor->log('admin_role.create', "Added role {$role->name}", 'AdminRole', $role->key, [
            'permissions' => ['from' => null, 'to' => $role->permissions],
        ]);

        return ApiResponse::data(['id' => $role->id, 'key' => $role->key], 'Role added.', 201);
    }

    public function updateRole(Request $request, AdminRole $role): JsonResponse
    {
        $v = $this->validateRole($request, $role);

        $before = ['name' => $role->name, 'description' => $role->description, 'permissions' => $role->permissions];
        $role->fill([
            'name' => $v['name'],
            'description' => $v['description'] ?? null,
            'permissions' => AdminPermissions::normalise($v['permissions']),
        ])->save();

        $changes = AdminAuditor::diff($before, ['name' => $role->name, 'description' => $role->description, 'permissions' => $role->permissions]);
        if ($changes) {
            $this->auditor->log('admin_role.update', "Updated role {$role->name}", 'AdminRole', $role->key, $changes);
        }

        return ApiResponse::message('Role saved.');
    }

    public function destroyRole(AdminRole $role): JsonResponse
    {
        $inUse = Admin::where('role', $role->key)->count();
        if ($inUse > 0) {
            $this->fail('role', "{$inUse} admin(s) still have this role. Give them another role first.");
        }

        $role->delete();
        $this->auditor->log('admin_role.delete', "Removed role {$role->name}", 'AdminRole', $role->key);

        return ApiResponse::message('Role removed.');
    }

    /** @return array{name: string, description?: ?string, permissions: list<string>} */
    private function validateRole(Request $request, ?AdminRole $role = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in(AdminPermissions::all())],
        ]);

        $taken = collect(AdminPermissions::PRESETS)->pluck('name')
            ->merge(AdminRole::when($role, fn ($q) => $q->whereKeyNot($role->id))->pluck('name'))
            ->map(fn ($n) => Str::lower($n));
        if ($taken->contains(Str::lower($v['name']))) {
            $this->fail('name', 'A role with this name already exists.');
        }

        return $v;
    }

    /** @return list<string> */
    private function roleKeys(): array
    {
        return array_merge(array_keys(AdminPermissions::PRESETS), AdminRole::pluck('key')->all());
    }

    /** @return array<string, string> key => name */
    private function roleNames(): array
    {
        return collect(AdminPermissions::PRESETS)->map(fn ($p) => $p['name'])
            ->merge(AdminRole::pluck('name', 'key'))->all();
    }

    private function activeSuperAdmins(): int
    {
        return Admin::whereIn('role', [AdminPermissions::SUPER_ADMIN, 'admin'])->where('is_active', true)->count();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
