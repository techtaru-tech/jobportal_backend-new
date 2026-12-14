<?php

namespace App\Models;

use App\Enums\NotificationAudience;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Services\JobPlanCatalog;
use App\Services\Payments\PaymentService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to pay for a plan. See the migration for why failed attempts
 * are kept.
 *
 * The plan is *not* activated here — `PaymentService` does that, and only
 * after the gateway reports a capture. Keeping the two apart is what stops a
 * client-driven "I paid, honest" request from granting a subscription.
 */
#[Fillable([
    'user_id', 'audience', 'plan_id', 'meta', 'amount_paise', 'currency',
    'method', 'status', 'gateway', 'gateway_order_id', 'gateway_ref', 'failure_reason', 'paid_at',
])]
class PaymentOrder extends Model
{
    protected function casts(): array
    {
        return [
            'audience' => NotificationAudience::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount_paise' => 'integer',
            'meta' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', PaymentStatus::Created);
    }

    /** The catalogue entry this order is buying, or null if it was retired. */
    public function plan(): ?array
    {
        return Subscription::planById($this->audience, $this->plan_id);
    }

    /**
     * The plan as it was when this order was opened — name, length and price
     * are admin settings and change over time; the order keeps what was sold.
     *
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    public static function snapshot(array $plan): array
    {
        return array_filter([
            'plan_name' => $plan['name'] ?? null,
            'plan_days' => isset($plan['days']) ? (int) $plan['days'] : null,
            // Sold at a location price: the place it was for (PlanPricing).
            'price_area' => $plan['price_area'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** What the order buys, as the receipt and the admin list show it. */
    public function planName(): string
    {
        // The name it was sold under, if recorded; today's name otherwise.
        $sold = trim((string) ($this->meta['plan_name'] ?? ''));
        if ($sold !== '') {
            return $sold;
        }

        if ($this->plan_id === PaymentService::JOB_PLAN) {
            $meta = $this->meta ?? [];

            return app(JobPlanCatalog::class)->label(
                (string) ($meta['tier'] ?? 'basic'),
                (string) ($meta['reach'] ?? 'district'),
                (int) ($meta['quantity'] ?? 1),
            );
        }

        // A one-off (e.g. the watermark-free resume) by its name, not its id.
        $oneOff = PaymentService::oneOffById((string) $this->plan_id);
        if ($oneOff !== null) {
            return (string) ($oneOff['name'] ?? $this->plan_id);
        }

        return $this->plan()['name'] ?? $this->plan_id;
    }

    /** `9900` -> `₹99`. Display only; the gateway is charged in paise. */
    public function amountLabel(): string
    {
        $rupees = $this->amount_paise / 100;

        return '₹'.rtrim(rtrim(number_format($rupees, 2, '.', ','), '0'), '.');
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'audience' => $this->audience->value,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->planName(),
            'meta' => $this->meta,
            'amount_paise' => $this->amount_paise,
            'amount_label' => $this->amountLabel(),
            'currency' => $this->currency,
            'method' => $this->method?->value,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'organisation' => ($this->meta ?? [])['organisation'] ?? null,
            'gateway' => $this->gateway,
            'gateway_ref' => $this->gateway_ref,
            'failure_reason' => $this->failure_reason,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            // The plan period this payment bought (null for one-offs, and
            // for orders paid before periods were recorded).
            'plan_days' => isset($this->meta['plan_days']) ? (int) $this->meta['plan_days'] : null,
            'period_start' => $this->meta['period_start'] ?? null,
            'period_end' => $this->meta['period_end'] ?? null,
            'refund_id' => $this->meta['refund_id'] ?? null,
            'refunded_at' => $this->meta['refunded_at'] ?? null,
            'refundable' => $this->status === PaymentStatus::Paid,
        ];
    }
}
