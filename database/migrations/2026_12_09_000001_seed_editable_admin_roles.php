<?php

use App\Support\AdminPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Roles become data. Manager, Moderator and Viewer move from code into
     * `admin_roles`, where a super admin can edit or delete them like any
     * other role; only Super admin stays fixed. Roles saved earlier with a
     * section-wide `x.manage` are rewritten into that section's actions.
     */
    public function up(): void
    {
        foreach (AdminPermissions::DEFAULT_ROLES as $key => $role) {
            if (DB::table('admin_roles')->where('key', $key)->exists()) {
                continue;
            }
            DB::table('admin_roles')->insert([
                'key' => $key,
                'name' => $role['name'],
                'description' => $role['description'],
                'permissions' => json_encode(AdminPermissions::normalise($role['permissions'])),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('admin_roles')->get() as $row) {
            $perms = json_decode((string) $row->permissions, true) ?: [];
            DB::table('admin_roles')->where('id', $row->id)
                ->update(['permissions' => json_encode(AdminPermissions::normalise($perms))]);
        }
    }

    public function down(): void
    {
        DB::table('admin_roles')->whereIn('key', array_keys(AdminPermissions::DEFAULT_ROLES))->delete();
    }
};
