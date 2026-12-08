<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A custom admin role added on the Team page. Presets live in AdminPermissions. */
#[Fillable(['key', 'name', 'description', 'permissions'])]
class AdminRole extends Model
{
    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }
}
