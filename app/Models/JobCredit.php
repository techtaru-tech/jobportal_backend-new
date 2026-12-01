<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Postings a paid job-plan order bought: `total` at one tier and reach.
 * Each posting submitted with it uses one; what is left is offered on the
 * next posting's plan step until `expires_at`.
 */
#[Fillable(['user_id', 'organisation_id', 'payment_order_id', 'tier', 'reach', 'total', 'used', 'expires_at'])]
class JobCredit extends Model
{
    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'used' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The company this credit posts for; null = any of the account's. */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** True when this credit can post a job of company [$organisationId]. */
    public function coversOrganisation(?int $organisationId): bool
    {
        return $this->organisation_id === null || $organisationId === null || $this->organisation_id === $organisationId;
    }

    /** Credits that can post company [$organisationId]'s jobs (null = no filter). */
    public function scopeForOrganisation(Builder $query, ?int $organisationId): Builder
    {
        return $organisationId === null
            ? $query
            : $query->where(fn (Builder $q) => $q->whereNull('organisation_id')->orWhere('organisation_id', $organisationId));
    }

    public function remaining(): int
    {
        return max(0, $this->total - $this->used);
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query
            ->whereColumn('used', '<', 'total')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
