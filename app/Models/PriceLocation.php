<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a buyer was last priced (see App\Services\PlanPricing): the district
 * found and how, the one before it (prices take the higher of the two for
 * 90 days after a change) and an admin's fix.
 *
 * @property int $id
 * @property int $user_id
 * @property string $audience
 * @property int $organisation_id
 * @property string|null $state
 * @property string|null $district
 * @property string $source
 * @property string $status
 * @property string|null $note
 * @property string|null $previous_state
 * @property string|null $previous_district
 * @property \Illuminate\Support\Carbon|null $changed_at
 * @property bool $is_override
 */
class PriceLocation extends Model
{
    protected $fillable = [
        'user_id', 'audience', 'organisation_id', 'state', 'district', 'source', 'status', 'note',
        'previous_state', 'previous_district', 'changed_at', 'is_override',
    ];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime', 'is_override' => 'boolean', 'organisation_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
