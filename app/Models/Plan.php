<?php

namespace App\Models;

use App\Enums\NotificationAudience;
use App\Services\PlanPricing;
use App\Services\PlanSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A paid plan, managed in Admin → Plans & pricing.
 *
 * `code` is what orders, job credits and subscriptions store — it never
 * changes, so a plan can be renamed, repriced or switched off without
 * touching anyone who bought it. A switched-off plan is no longer sold;
 * those who have it keep it until it runs out.
 *
 * The free plan of each side is not a row: it is the free limits in
 * PlanSettings.
 *
 * @property int $id
 * @property string $audience
 * @property string $code
 * @property string $name
 * @property int $price_paise
 * @property int $days
 * @property int|null $job_posts
 * @property bool $includes_resume
 * @property array|null $features
 * @property bool $is_active
 * @property bool $is_popular
 * @property int $sort_order
 */
class Plan extends Model
{
    protected $fillable = [
        'audience', 'code', 'name', 'price_paise', 'days', 'job_posts',
        'includes_resume', 'features', 'is_active', 'is_popular', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_paise' => 'integer',
            'days' => 'integer',
            'job_posts' => 'integer',
            'includes_resume' => 'boolean',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_popular' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Older ids that mean today's first employer plan: the job-credit tier
     * `monthly`, and the retired ₹999 `recruiter_business`.
     */
    public const ALIASES = [
        'monthly' => PlanSettings::RECRUITER_PAID,
        PlanSettings::RECRUITER_LEGACY => PlanSettings::RECRUITER_PAID,
    ];

    public static function byCode(?string $code): ?self
    {
        if ($code === null || $code === '') {
            return null;
        }

        return self::query()->where('code', self::ALIASES[$code] ?? $code)->first();
    }

    /** What a buyer in pricing context [$loc] pays — its district's zone % on (see PlanPricing). */
    public function priceAt(?array $loc): int
    {
        return PlanPricing::price($this, $loc);
    }

    public function scopeFor(Builder $query, NotificationAudience $audience): Builder
    {
        return $query->where('audience', $audience->value)->orderBy('sort_order')->orderBy('id');
    }

    /** The plans on sale on one side, in their order. */
    public static function activeFor(NotificationAudience $audience): Collection
    {
        return self::query()->for($audience)->where('is_active', true)->get();
    }

    public function audienceEnum(): NotificationAudience
    {
        return NotificationAudience::from($this->audience);
    }

    public function isRecruiter(): bool
    {
        return $this->audience === NotificationAudience::Recruiter->value;
    }

    public function isUnlimited(): bool
    {
        return $this->job_posts === null;
    }

    /** "Unlimited job posts for 30 days" / "5 job posts for 30 days". */
    public function postsLine(): string
    {
        return ($this->isUnlimited() ? 'Unlimited job posts' : PlanSettings::count($this->job_posts, 'job post'))
            .' for '.$this->days.' days';
    }

    /** @return array<int, string> the lines on the plan card */
    public function featureLines(): array
    {
        $extra = array_values(array_filter(array_map('trim', $this->features ?? [])));

        if ($this->isRecruiter()) {
            return array_values(array_merge([
                $this->postsLine(),
                'Each job stays live for '.PlanSettings::int('job_live_days').' days',
                'View, shortlist and chat with applicants',
            ], $extra, ['Price includes GST']));
        }

        return array_values(array_filter(array_merge([
            "Unlimited job applications for {$this->days} days",
            'Smart Apply one-tap applying',
            $this->includes_resume ? 'Watermark-free resume downloads' : null,
        ], $extra, ['Price includes GST'])));
    }

    /** The plan as the catalogue (`/subscriptions`, the website) shows it. */
    public function toCatalogue(?array $loc = null): array
    {
        $price = PlanPricing::price($this, $loc);

        return [
            'id' => $this->code,
            'name' => $this->name,
            'price_label' => PlanSettings::rupees($price),
            'price_paise' => $price,
            // The plan's own price, and the district `price_paise` is for
            // when its zone changes it (null otherwise).
            'base_price_paise' => $this->price_paise,
            'price_area' => PlanPricing::area($loc),
            'billing_period' => PlanSettings::period($this->days),
            'is_free' => false,
            'is_popular' => $this->is_popular,
            'is_active' => $this->is_active,
            'days' => $this->days,
            'gst_included' => true,
            'features' => $this->featureLines(),
            'limits' => $this->isRecruiter()
                ? ['job_posts' => $this->job_posts]
                : ['applications' => null, 'watermark_free_resume' => $this->includes_resume],
        ];
    }

    /** For the admin panel: everything, plus how many have bought it. */
    public function toAdmin(): array
    {
        return [
            'id' => $this->id,
            'audience' => $this->audience,
            'code' => $this->code,
            'name' => $this->name,
            'price' => $this->price_paise / 100,
            'price_label' => PlanSettings::rupees($this->price_paise),
            'days' => $this->days,
            'job_posts' => $this->job_posts,
            'includes_resume' => $this->includes_resume,
            'features' => $this->features ?? [],
            'feature_lines' => $this->featureLines(),
            'is_active' => $this->is_active,
            'is_popular' => $this->is_popular,
            'sort_order' => $this->sort_order,
            'sold' => $this->soldCount(),
        ];
    }

    /** Paid orders for this plan — a plan anyone bought is never deleted. */
    public function soldCount(): int
    {
        $codes = array_merge([$this->code], array_keys(array_filter(self::ALIASES, fn ($to) => $to === $this->code)));

        return PaymentOrder::query()
            ->whereIn('status', ['paid', 'refunded'])
            ->where(fn (Builder $q) => $q
                ->whereIn('plan_id', $codes)
                ->orWhere(fn (Builder $j) => $j
                    ->where('plan_id', \App\Services\Payments\PaymentService::JOB_PLAN)
                    ->whereIn('meta->tier', $codes)))
            ->count();
    }
}
