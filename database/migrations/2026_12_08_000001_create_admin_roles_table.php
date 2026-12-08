<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Role-based admin panel. The preset roles (super admin,
     * moderator, manager, viewer) live in code — see
     * App\Support\AdminPermissions — so they can never be edited into
     * uselessness. This table holds the custom roles a super admin adds.
     */
    public function up(): void
    {
        Schema::create('admin_roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->json('permissions');
            $table->timestamps();
        });

        Schema::table('admins', function (Blueprint $table) {
            $table->string('role', 40)->default('super_admin')->change();
        });

        // Before roles, `admin` meant "can do everything".
        DB::table('admins')->where('role', 'admin')->update(['role' => 'super_admin']);
    }

    public function down(): void
    {
        DB::table('admins')->where('role', 'super_admin')->update(['role' => 'admin']);
        Schema::dropIfExists('admin_roles');
    }
};
