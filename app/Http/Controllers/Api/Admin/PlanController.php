<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\NotificationAudience;
use App\Http\Controllers\Api\ApiController;
use App\Models\AppSetting;
use App\Models\Plan;
use App\Services\AdminAuditor;
use App\Services\PlanSettings;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Admin → Plans & pricing.
 *
 *  GET    /admin/plans              the free limits, every plan, and the
 *                                   catalogues exactly as users see them
 *  PUT    /admin/plans              save the free limits (admin:write)
 *  POST   /admin/plans/items        add a plan (admin:write)
 *  PATCH  /admin/plans/items/{id}   change a plan — price, days, name, on/off…
 *  DELETE /admin/plans/items/{id}   remove a plan nobody has bought
 *
 * Prices are typed in rupees and include GST; they are stored in paise. A
 * change reaches the website and the app on their next request. Orders
 * already opened keep their amount, and whoever bought a plan keeps it as
 * bought (price, days) — a switched-off plan is only no longer sold.
 */
class PlanController extends ApiController
{
    /** The settings that are not a plan: free limits, live days, resume. */
    private const SETTINGS = ['recruiter_free_jobs', 'job_live_days', 'seeker_free_applications', 'resume_price_paise'];

    public function __construct(private readonly AdminAuditor $auditor) {}

    public function index(): JsonResponse
    {
        return ApiResponse::data($this->payload());
    }

    /** PUT /admin/plans — the free limits, job live days and resume price. */
    public function update(Request $request): JsonResponse
    {
        $v = $request->validate([
            'recruiter_free_jobs' => ['required', 'integer', 'min:0', 'max:100'],
            'job_live_days' => ['required', 'integer', 'min:1', 'max:366'],
            'seeker_free_applications' => ['required', 'integer', 'min:0', 'max:1000'],
            'resume_price' => ['required', 'numeric', 'min:1', 'max:100000'],
        ]);

        if ($missing = $this->missingTables()) {
            return $missing;
        }

        $next = [
            'recruiter_free_jobs' => (int) $v['recruiter_free_jobs'],
            'job_live_days' => (int) $v['job_live_days'],
            'seeker_free_applications' => (int) $v['seeker_free_applications'],
            'resume_price_paise' => (int) round($v['resume_price'] * 100),
        ];

        $before = PlanSettings::all();
        $changed = [];
        foreach ($next as $name => $value) {
            if ($before[$name] === $value) {
                continue;
            }
            $changed[$name] = ['from' => $before[$name], 'to' => $value];
            AppSetting::put(PlanSettings::key($name), (string) $value, false, $request->user()?->id);
        }

        if ($changed !== []) {
            $this->auditor->log(
                action: 'plans.update',
                summary: 'Updated free limits and settings',
                subjectType: 'AppSetting',
                subjectId: null,
                changes: $changed,
            );
        }

        return ApiResponse::data($this->payload(), $changed === [] ? 'No changes.' : 'Saved — live on the website and the app now.');
    }

    /** POST /admin/plans/items */
    public function store(Request $request): JsonResponse
    {
        if ($missing = $this->missingTables()) {
            return $missing;
        }

        $v = $this->validatePlan($request, true);
        $audience = NotificationAudience::from($v['audience']);

        $plan = Plan::create($this->attributes($v, $audience) + [
            'audience' => $audience->value,
            // Final code below, once the id is known.
            'code' => 'new_'.uniqid(),
            'sort_order' => $v['sort_order'] ?? ((int) Plan::query()->for($audience)->max('sort_order') + 1),
        ]);
        $plan->forceFill([
            'code' => ($audience === NotificationAudience::Recruiter ? 'recruiter' : 'seeker').'_plan_'.$plan->id,
        ])->save();
        $this->keepOnePopular($plan);

        $this->auditor->log(
            action: 'plans.create',
            summary: "Added the {$plan->name} plan (".PlanSettings::rupees($plan->price_paise).", {$plan->days} days) for "
                .($plan->isRecruiter() ? 'employers' : 'job seekers'),
            subjectType: 'Plan',
            subjectId: $plan->code,
            changes: ['plan' => ['from' => null, 'to' => $plan->toAdmin()]],
        );

        return ApiResponse::data($this->payload(), "{$plan->name} plan added".($plan->is_active ? ' — on sale now.' : ' (inactive).'), 201);
    }

    /** PATCH /admin/plans/items/{plan} */
    public function updatePlan(Request $request, int $plan): JsonResponse
    {
        $plan = Plan::findOrFail($plan);
        $v = $this->validatePlan($request, false);

        $next = $this->attributes($v, $plan->audienceEnum(), $plan);
        if (array_key_exists('sort_order', $v)) {
            $next['sort_order'] = (int) $v['sort_order'];
        }

        if ($plan->is_active && ($next['is_active'] ?? true) === false && $this->isLastActive($plan)) {
            return ApiResponse::error($this->lastActiveMessage($plan), 422);
        }

        $before = $plan->only(array_keys($next));
        $plan->fill($next)->save();
        $this->keepOnePopular($plan);

        $changes = collect($next)
            ->filter(fn ($value, $key) => $before[$key] !== $plan->{$key})
            ->map(fn ($value, $key) => ['from' => $before[$key], 'to' => $plan->{$key}])
            ->all();

        if ($changes !== []) {
            $this->auditor->log(
                action: 'plans.change',
                summary: "Changed the {$plan->name} plan",
                subjectType: 'Plan',
                subjectId: $plan->code,
                changes: $changes,
            );
        }

        $message = match (true) {
            $changes === [] => 'No changes.',
            isset($changes['is_active']) && $plan->is_active => "{$plan->name} is on sale again.",
            isset($changes['is_active']) => "{$plan->name} is no longer sold. Whoever has it keeps it until it ends.",
            default => "{$plan->name} saved — live on the website and the app now.",
        };

        return ApiResponse::data($this->payload(), $message);
    }

    /** DELETE /admin/plans/items/{plan} — only a plan nobody has bought. */
    public function destroy(int $plan): JsonResponse
    {
        $plan = Plan::findOrFail($plan);

        if ($plan->soldCount() > 0) {
            return ApiResponse::error('People have bought this plan, so it is kept for their records. Switch it off instead — it will no longer be sold.', 422);
        }
        if ($plan->is_active && $this->isLastActive($plan)) {
            return ApiResponse::error($this->lastActiveMessage($plan), 422);
        }

        $snapshot = $plan->toAdmin();
        $plan->delete();

        $this->auditor->log(
            action: 'plans.delete',
            summary: "Deleted the {$snapshot['name']} plan",
            subjectType: 'Plan',
            subjectId: $snapshot['code'],
            changes: ['plan' => ['from' => $snapshot, 'to' => null]],
        );

        return ApiResponse::data($this->payload(), "{$snapshot['name']} plan deleted.");
    }

    /**
     * PUT /admin/plans/order — { audience, ids: [...] }: the plans of one side
     * in the order users should see them (website, app, admin). Every plan of
     * that side must be listed once.
     */
    public function reorder(Request $request): JsonResponse
    {
        $v = $request->validate([
            'audience' => ['required', Rule::in([NotificationAudience::Recruiter->value, NotificationAudience::JobSeeker->value])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $audience = NotificationAudience::from($v['audience']);
        $plans = Plan::query()->for($audience)->get()->keyBy('id');
        $ids = array_map('intval', $v['ids']);

        if (count($ids) !== $plans->count() || array_diff($ids, $plans->keys()->all()) !== []) {
            return ApiResponse::error('The plan list changed — reload the page and try again.', 422);
        }

        $before = $plans->values()->pluck('name')->all();
        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $plans) {
            foreach ($ids as $i => $id) {
                $plans[$id]->forceFill(['sort_order' => $i + 1])->save();
            }
        });
        $after = array_map(fn ($id) => $plans[$id]->name, $ids);

        $this->auditor->log(
            action: 'plans.reorder',
            summary: 'Reordered the '.($audience === NotificationAudience::Recruiter ? 'employer' : 'job seeker').' plans: '.implode(' → ', $after),
            subjectType: 'Plan',
            subjectId: $audience->value,
            changes: ['order' => ['from' => $before, 'to' => $after]],
        );

        return ApiResponse::data($this->payload(), 'Plan order saved — users see them in this order now.');
    }

    // ── helpers ────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validatePlan(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'audience' => [$creating ? 'required' : 'prohibited', Rule::in([NotificationAudience::Recruiter->value, NotificationAudience::JobSeeker->value])],
            'name' => [$required, 'string', 'min:2', 'max:30'],
            'price' => [$required, 'numeric', 'min:1', 'max:1000000'],
            'days' => [$required, 'integer', 'min:1', 'max:366'],
            // Employer plans: null = unlimited job posts.
            'job_posts' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'includes_resume' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array', 'max:8'],
            'features.*' => ['nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
            'is_popular' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ], [
            'price.min' => 'The price must be at least ₹1.',
        ]);
    }

    /** @return array<string, mixed> the plan columns from validated input */
    private function attributes(array $v, NotificationAudience $audience, ?Plan $plan = null): array
    {
        $out = [];
        if (array_key_exists('name', $v)) {
            $out['name'] = trim($v['name']);
        }
        if (array_key_exists('price', $v)) {
            $out['price_paise'] = (int) round($v['price'] * 100);
        }
        if (array_key_exists('days', $v)) {
            $out['days'] = (int) $v['days'];
        }
        if ($audience === NotificationAudience::Recruiter) {
            if (array_key_exists('job_posts', $v) || $plan === null) {
                $out['job_posts'] = isset($v['job_posts']) ? (int) $v['job_posts'] : null;
            }
        } elseif (array_key_exists('includes_resume', $v) || $plan === null) {
            $out['includes_resume'] = (bool) ($v['includes_resume'] ?? false);
        }
        if (array_key_exists('features', $v)) {
            $out['features'] = array_values(array_filter(array_map(fn ($f) => trim((string) $f), $v['features'])));
        }
        foreach (['is_active', 'is_popular'] as $flag) {
            if (array_key_exists($flag, $v) || $plan === null) {
                $out[$flag] = (bool) ($v[$flag] ?? ($flag === 'is_active'));
            }
        }

        return $out;
    }

    /** One "Popular" badge per side: marking a plan popular unmarks the rest. */
    private function keepOnePopular(Plan $plan): void
    {
        if ($plan->is_popular) {
            Plan::query()->where('audience', $plan->audience)->whereKeyNot($plan->id)->update(['is_popular' => false]);
        }
    }

    private function isLastActive(Plan $plan): bool
    {
        return ! Plan::query()->where('audience', $plan->audience)->where('is_active', true)->whereKeyNot($plan->id)->exists();
    }

    private function lastActiveMessage(Plan $plan): string
    {
        return 'This is the only '.($plan->isRecruiter() ? 'employer' : 'job seeker')
            .' plan on sale. Add or switch on another plan first, so there is always one to buy.';
    }

    private function missingTables(): ?JsonResponse
    {
        // A server that pulled the code but never migrated would otherwise
        // answer a bare 500 here.
        return Schema::hasTable('app_settings') && Schema::hasTable('plans')
            ? null
            : ApiResponse::error('Plans can’t be saved yet: run "php artisan migrate" on the server.', 503);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $s = PlanSettings::all();
        $plans = Schema::hasTable('plans')
            ? Plan::query()->orderBy('sort_order')->orderBy('id')
                ->get()
            : collect();

        return [
            'form' => [
                'recruiter_free_jobs' => $s['recruiter_free_jobs'],
                'job_live_days' => $s['job_live_days'],
                'seeker_free_applications' => $s['seeker_free_applications'],
                'resume_price' => $s['resume_price_paise'] / 100,
            ],
            'plans' => [
                'recruiter' => $plans->where('audience', NotificationAudience::Recruiter->value)->map->toAdmin()->values()->all(),
                'jobSeeker' => $plans->where('audience', NotificationAudience::JobSeeker->value)->map->toAdmin()->values()->all(),
            ],
            // What users see, so the page can preview the cards.
            'preview' => [
                'recruiter' => PlanSettings::catalogue(NotificationAudience::Recruiter),
                'jobSeeker' => PlanSettings::catalogue(NotificationAudience::JobSeeker),
                'resume' => PlanSettings::oneOff(PlanSettings::RESUME),
            ],
        ];
    }
}
