<?php

namespace App\Services;

use App\Enums\JobPostingStatus;
use App\Enums\NotificationAudience;
use App\Models\JobCredit;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Post a Job ▸ Choose plan.
 *
 * Managed in Admin → Plans & pricing:
 *
 *  - every employer's first `recruiter_free_jobs` postings are free, for the
 *    life of the account (a `free` credit, created the first time it is
 *    needed);
 *  - after that, one of the employer plans on sale (`plans` rows): one
 *    payment, unlimited or N postings until it lapses — a credit whose
 *    `tier` is the plan's code (the first plan's older credits say
 *    `monthly`).
 *
 * Plans are per company: a plan credit names the company it was bought for
 * (`organisation_id`) and posts only that company's jobs, so an employer
 * with two companies buys a plan for each. The free posts belong to the
 * account (no company); so do plans bought before plans were per company.
 *
 * Every kind is a `job_credits` row, so spending one is the same `useCredit`
 * path (paid flag, auto-approval, document hold, refunds). The Basic /
 * Silver / Gold packs are retired: an old unspent pack stays usable until it
 * runs out or lapses.
 *
 * The API keeps the shape the clients already parse — tiers × reaches ×
 * quantities with a price grid and the usable credits — one tier per plan.
 */
class JobPlanCatalog
{
    /** The first employer plan's credits from before plans were rows. */
    public const MONTHLY = 'monthly';

    public const FREE = 'free';

    public const REACH = 'district';

    /** An unlimited plan credit's `total`: no practical ceiling. */
    public const UNLIMITED = 1_000_000;

    /** How long an approved posting stays live (any plan). */
    public static function liveDays(?string $tier = null): int
    {
        return max(1, PlanSettings::int('job_live_days'));
    }

    /** @return Collection<int, Plan> the employer plans on sale, in order */
    public function plans(): Collection
    {
        return Plan::activeFor(NotificationAudience::Recruiter)->toBase();
    }

    /** The plan [$tier] names when it is on sale, else null. */
    public function planOnSale(string $tier): ?Plan
    {
        $plan = Plan::byCode($tier);

        return $plan !== null && $plan->isRecruiter() && $plan->is_active ? $plan : null;
    }

    /** The plan shown first: the popular one, else the first. */
    public function headlinePlan(): ?Plan
    {
        $plans = $this->plans();

        return $plans->firstWhere('is_popular', true) ?? $plans->first();
    }

    /** With [$loc] (see PlanPricing), each plan at that place's price. */
    public function tiers(?array $loc = null): array
    {
        return $this->plans()
            ->mapWithKeys(fn (Plan $plan) => [$plan->code => [
                'name' => $plan->name,
                'popular' => $plan->is_popular,
                'live_days' => self::liveDays(),
                'days' => $plan->days,
                'job_posts' => $plan->job_posts,
                'unlimited' => $plan->isUnlimited(),
                'gst_included' => true,
                'price_paise' => $plan->priceAt($loc),
                'price_label' => self::rupees($plan->priceAt($loc)),
                'features' => $plan->featureLines(),
            ]])
            ->all();
    }

    public function reaches(): array
    {
        return [
            self::REACH => [
                'name' => 'District',
                'description' => 'Shown to candidates in the job’s district.',
            ],
        ];
    }

    public function quantities(): array
    {
        return [1];
    }

    public function maxQuantity(): int
    {
        return 1;
    }

    /** [price, mrp] for a plan on sale; null for anything else. */
    public function unitPrice(string $tier, string $reach, int $quantity, ?array $loc = null): ?array
    {
        $plan = $this->planOnSale($tier);

        return $plan === null ? null : [$plan->priceAt($loc), null];
    }

    /** What the plan costs at [$loc] — the company's place (see PlanPricing). */
    public function requireTotal(string $tier, string $reach, int $quantity, ?array $loc = null): int
    {
        $plan = $this->planOnSale($tier);
        if ($plan === null) {
            throw ValidationException::withMessages(['tier' => ['That plan is not available.']])->status(422);
        }
        $price = $plan->priceAt($loc);
        if ($price <= 0) {
            throw ValidationException::withMessages(['tier' => ['That plan has no price set yet.']])->status(422);
        }

        // A plan is bought once, whatever quantity an older client sends.
        return $price;
    }

    public function label(string $tier, string $reach, int $quantity): string
    {
        if ($tier === self::FREE) {
            return $quantity === 1 ? 'Free job post' : "{$quantity} free job posts";
        }

        $plan = Plan::byCode($tier);
        if ($plan !== null && $plan->isRecruiter()) {
            return $plan->name.' plan · '.($plan->isUnlimited() ? 'unlimited job posts' : PlanSettings::count($plan->job_posts, 'job post'));
        }

        return ucfirst($tier).' · '.$quantity.' '.($quantity === 1 ? 'posting' : 'postings');
    }

    /**
     * Credits this employer can spend now: a running plan first (the one
     * ending soonest), then any old pack, then the free post (kept for when
     * no plan is running).
     */
    public function usableCredits(User $user, ?int $organisationId = null): Collection
    {
        $this->ensureFreeCredit($user);

        return JobCredit::query()
            ->where('user_id', $user->id)
            ->forOrganisation($organisationId)
            ->usable()
            ->orderByRaw('case when tier = ? then 1 else 0 end', [self::FREE])
            ->orderByRaw('expires_at is null, expires_at asc')
            ->get();
    }

    /** The plan this employer has running, if any (the latest-ending one). */
    public function activePlanCredit(User $user, ?int $organisationId = null): ?JobCredit
    {
        return JobCredit::query()
            ->where('user_id', $user->id)
            ->forOrganisation($organisationId)
            ->where('tier', '!=', self::FREE)
            ->whereNotNull('expires_at')
            ->usable()
            ->orderByDesc('expires_at')
            ->first();
    }

    /** Older name for [activePlanCredit]. */
    public function activeMonthly(User $user): ?JobCredit
    {
        return $this->activePlanCredit($user);
    }

    /**
     * The free posts, as one credit per account. Created on first use and
     * kept in step with the admin setting: raising the number gives everyone
     * the extra posts, lowering it (or 0) takes away only what is unused.
     *
     * An account that posted before credits existed has already had its free
     * posts: those postings are counted as used.
     */
    public function ensureFreeCredit(User $user): void
    {
        $free = PlanSettings::int('recruiter_free_jobs');
        $credit = JobCredit::query()
            ->where('user_id', $user->id)
            ->where('tier', self::FREE)
            ->first();

        if ($credit === null) {
            if ($free <= 0) {
                return;
            }
            $earlier = $user->jobPostings()
                ->whereNull('job_credit_id')
                ->where('posting_status', '!=', JobPostingStatus::Draft->value)
                ->count();

            JobCredit::create([
                'user_id' => $user->id,
                'payment_order_id' => null,
                'tier' => self::FREE,
                'reach' => self::REACH,
                'total' => $free,
                'used' => min($free, $earlier),
                'expires_at' => null,
            ]);

            return;
        }

        $total = max($credit->used, $free);
        if ($credit->total !== $total) {
            $credit->forceFill(['total' => $total])->save();
        }
    }

    /**
     * Starts [$plan]: its job posts (or unlimited) for its days. Bought again
     * while the same plan is still running, the new period starts where the
     * running one ends.
     */
    public function grantPlan(User $user, Plan $plan, ?int $paymentOrderId, ?int $organisationId = null): JobCredit
    {
        $codes = array_merge([$plan->code], array_keys(array_filter(Plan::ALIASES, fn ($to) => $to === $plan->code)));
        $running = JobCredit::query()
            ->where('user_id', $user->id)
            ->forOrganisation($organisationId)
            ->whereIn('tier', $codes)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('expires_at')
            ->first();
        $from = $running?->expires_at?->copy() ?? now();

        return JobCredit::create([
            'user_id' => $user->id,
            'organisation_id' => $organisationId,
            'payment_order_id' => $paymentOrderId,
            'tier' => $plan->code,
            'reach' => self::REACH,
            'total' => $plan->job_posts ?? self::UNLIMITED,
            'used' => 0,
            'expires_at' => $from->addDays(max(1, $plan->days)),
        ]);
    }

    /** Starts the first employer plan — what older call sites mean by "the plan". */
    public function grantMonthly(User $user, ?int $paymentOrderId, ?int $organisationId = null): JobCredit
    {
        $plan = Plan::byCode(PlanSettings::RECRUITER_PAID) ?? $this->headlinePlan();

        return $this->grantPlan($user, $plan, $paymentOrderId, $organisationId);
    }

    /**
     * The catalogue, and what [$user] can post with. With [$organisationId]
     * only the credits that post that company's jobs; `companies` lists the
     * plan each of the account's companies has running.
     */
    public function toApi(?User $user = null, ?int $organisationId = null): array
    {
        $credits = $user === null ? collect() : $this->usableCredits($user, $organisationId);
        $running = $user === null ? null : $this->activePlanCredit($user, $organisationId);
        $free = $credits->firstWhere('tier', self::FREE);
        $plans = $this->plans();
        $headline = $this->headlinePlan();
        // Prices for where the company is (see PlanPricing).
        $loc = PlanPricing::forUser($user, NotificationAudience::Recruiter, $organisationId);

        return [
            'tiers' => collect($this->tiers($loc))
                ->map(fn (array $t, string $id) => ['id' => $id] + $t)
                ->values()
                ->all(),
            'reaches' => collect($this->reaches())
                ->map(fn (array $r, string $id) => ['id' => $id] + $r)
                ->values()
                ->all(),
            'quantities' => $this->quantities(),
            'max_quantity' => $this->maxQuantity(),
            'prices' => (object) $plans
                ->mapWithKeys(fn (Plan $plan) => [$plan->code => [self::REACH => ['1' => [
                    'price_paise' => $plan->priceAt($loc),
                    'mrp_paise' => null,
                    'price_label' => self::rupees($plan->priceAt($loc)),
                    'mrp_label' => null,
                    'discount_percent' => 0,
                ]]]])
                ->all(),
            'credits' => $credits
                ->map(fn (JobCredit $c) => [
                    'id' => $c->id,
                    'tier' => $c->tier,
                    'reach' => $c->reach,
                    'label' => $this->creditLabel($c),
                    'organisation_id' => $c->organisation_id === null ? null : \App\Support\PublicId::encode('org', $c->organisation_id),
                    'organisation' => $c->organisation?->name,
                    'unlimited' => $c->total >= self::UNLIMITED,
                    // Older clients print "N postings left": an unlimited
                    // plan reports a round number rather than a million.
                    'remaining' => $c->total >= self::UNLIMITED ? 999 : $c->remaining(),
                    'expires_at' => $c->expires_at?->toIso8601String(),
                ])
                ->values()
                ->all(),

            // The headline plan, for screens that show one; `plans` has all.
            'plan' => $headline === null ? null : $this->planSummary($headline, $loc),
            'plans' => $plans->map(fn (Plan $plan) => $this->planSummary($plan, $loc))->values()->all(),
            // The place these prices are for, as the account's details say.
            'price_location' => $loc,
            'free_jobs' => PlanSettings::int('recruiter_free_jobs'),
            'free_jobs_left' => $free?->remaining() ?? 0,
            'active_plan' => $running === null ? null : [
                'credit_id' => $running->id,
                'name' => Plan::byCode($running->tier)?->name,
                'organisation' => $running->organisation?->name,
                'expires_at' => $running->expires_at?->toIso8601String(),
                'expires_label' => $running->expires_at?->format('j M Y'),
            ],
            'plans_per_company' => true,
            'companies' => $user === null ? [] : $user->organisations()->orderBy('name')->get()
                ->map(function (\App\Models\Organisation $org) use ($user) {
                    $plan = $this->activePlanCredit($user, $org->id);

                    return [
                        'id' => \App\Support\PublicId::encode('org', $org->id),
                        'name' => $org->name,
                        'active_plan' => $plan === null ? null : [
                            'name' => Plan::byCode($plan->tier)?->name,
                            'for_all_companies' => $plan->organisation_id === null,
                            'expires_at' => $plan->expires_at?->toIso8601String(),
                            'expires_label' => $plan->expires_at?->format('j M Y'),
                        ],
                    ];
                })->values()->all(),
        ];
    }

    private function planSummary(Plan $plan, ?array $loc = null): array
    {
        $price = PlanPricing::price($plan, $loc);

        return [
            'id' => $plan->code,
            'name' => $plan->name,
            'price_paise' => $price,
            'price_label' => self::rupees($price),
            'base_price_paise' => $plan->price_paise,
            'price_area' => PlanPricing::area($loc),
            'days' => $plan->days,
            'job_posts' => $plan->job_posts,
            'unlimited' => $plan->isUnlimited(),
            'is_popular' => $plan->is_popular,
            'gst_included' => true,
            'job_live_days' => self::liveDays(),
            'features' => $plan->featureLines(),
        ];
    }

    private function creditLabel(JobCredit $c): string
    {
        if ($c->tier === self::FREE) {
            return $c->remaining() === 1 ? 'Your free job post' : $c->remaining().' free job posts';
        }

        $plan = Plan::byCode($c->tier);
        if ($plan !== null) {
            $posts = $c->total >= self::UNLIMITED
                ? 'unlimited job posts'
                : PlanSettings::count($c->remaining(), 'job post').' left';

            return $plan->name.' plan'.($c->organisation ? ' for '.$c->organisation->name : '')
                .' · '.$posts.' till '.$c->expires_at?->format('j M Y');
        }

        return $this->label($c->tier, $c->reach, $c->remaining());
    }

    public static function rupees(int $paise): string
    {
        return PlanSettings::rupees($paise);
    }
}
