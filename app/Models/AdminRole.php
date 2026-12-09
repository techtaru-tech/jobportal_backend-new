<?php

namespace App\Models;

use App\Support\AdminPermissions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin role a super admin manages on the Team page. Every role except the
 * fixed Super admin is one of these rows.
 */
#[Fillable(['key', 'name', 'description', 'permissions'])]
class AdminRole extends Model
{
    public const SUPER_ADMIN_NAME = 'Super admin';

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    /** @return list<string> every role an admin can be given */
    public static function keys(): array
    {
        return array_merge([AdminPermissions::SUPER_ADMIN], static::orderBy('name')->pluck('key')->all());
    }

    public static function nameOf(string $key): string
    {
        if ($key === AdminPermissions::SUPER_ADMIN) {
            return self::SUPER_ADMIN_NAME;
        }

        return static::where('key', $key)->value('name') ?? $key;
    }
}
