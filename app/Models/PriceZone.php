<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A price zone: a % on every plan's price for the districts in it
 * (see App\Services\PlanPricing).
 *
 * @property int $id
 * @property string $name
 * @property int $percent
 * @property bool $is_default
 * @property int $sort_order
 */
class PriceZone extends Model
{
    protected $fillable = ['name', 'percent', 'is_default', 'sort_order'];

    protected function casts(): array
    {
        return ['percent' => 'integer', 'is_default' => 'boolean', 'sort_order' => 'integer'];
    }

    public function areas(): HasMany
    {
        return $this->hasMany(PriceZoneArea::class);
    }

    /** "+20%", "−30%", "same price". */
    public function percentLabel(): string
    {
        return $this->percent === 0 ? 'same price' : ($this->percent > 0 ? '+' : '−').abs($this->percent).'%';
    }
}
