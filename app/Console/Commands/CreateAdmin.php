<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Support\AdminPermissions;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Adds (or resets) an admin-panel login from the server, for the first super
 * admin or when nobody can sign in any more. Everyone else is added on the
 * panel's Admin team page.
 *
 *   php artisan admin:create owner@inthes.com --name="Owner" --role=super_admin
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {--name=} {--role=super_admin} {--password=}';

    protected $description = 'Create an admin panel login, or reset its password and role';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        $roles = array_merge(array_keys(AdminPermissions::PRESETS), AdminRole::pluck('key')->all());
        if (! in_array($role, $roles, true)) {
            $this->error('Unknown role. One of: '.implode(', ', $roles));

            return self::FAILURE;
        }

        $email = Str::lower((string) $this->argument('email'));
        $password = (string) ($this->option('password') ?: Str::password(14, symbols: false));
        if (strlen($password) < 8) {
            $this->error('Password must be at least 8 characters.');

            return self::FAILURE;
        }

        $admin = Admin::updateOrCreate(['email' => $email], [
            'name' => $this->option('name') ?: (Admin::where('email', $email)->value('name') ?? Str::before($email, '@')),
            'password' => $password,
            'role' => $role,
            'is_active' => true,
        ]);
        $admin->tokens()->delete();

        $this->info("Admin ready: {$admin->email} ({$role})");
        if (! $this->option('password')) {
            $this->line("Password: {$password}");
        }

        return self::SUCCESS;
    }
}
