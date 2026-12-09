<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use App\Support\AdminPermissions;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An admin-panel operator.
 *
 * A separate authenticatable from [User] on purpose — see the `admins`
 * migration for why an `admin` case on `UserRole` would be a
 * privilege-escalation hole rather than a shortcut. Consequences worth knowing:
 *
 *  - Admins authenticate with email + password, not phone + OTP.
 *  - Their Sanctum tokens are minted with the `admin` ability, and
 *    [EnsureIsAdmin] additionally checks the token's owner really is an
 *    `Admin`, so an app user's `['*']` token can never reach an admin route.
 *  - Nothing in the app's own code path knows this table exists.
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class Admin extends Authenticatable
{
    use HasApiTokens;

    /** The ability every admin token carries; checked by [EnsureIsAdmin]. */
    public const ABILITY = 'admin';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class)->latest();
    }

    /** The role key, with the pre-roles `admin` read as super admin. */
    public function roleKey(): string
    {
        return AdminPermissions::LEGACY_ALIASES[$this->role] ?? (string) $this->role;
    }

    public function isSuperAdmin(): bool
    {
        return $this->roleKey() === AdminPermissions::SUPER_ADMIN;
    }

    /** @var list<string>|null */
    private ?array $resolvedPermissions = null;

    /**
     * What this operator's role allows: everything for Super admin, otherwise
     * the role's row in `admin_roles`. A role that no longer exists allows
     * nothing.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        if ($this->resolvedPermissions !== null) {
            return $this->resolvedPermissions;
        }

        if ($this->isSuperAdmin()) {
            return $this->resolvedPermissions = ['*'];
        }

        $perms = AdminRole::where('key', $this->roleKey())->value('permissions') ?? [];
        if (is_string($perms)) {
            $perms = json_decode($perms, true) ?: [];
        }

        return $this->resolvedPermissions = AdminPermissions::normalise($perms);
    }

    /** Named so it does not shadow Authorizable::can(). */
    public function hasPermission(string $permission): bool
    {
        return AdminPermissions::allows($this->permissions(), $permission);
    }

    /** Whether this operator may change anything at all. */
    public function canWrite(): bool
    {
        foreach ($this->permissions() as $p) {
            if ($p === '*' || ! str_ends_with($p, '.view')) {
                return true;
            }
        }

        return false;
    }
}
