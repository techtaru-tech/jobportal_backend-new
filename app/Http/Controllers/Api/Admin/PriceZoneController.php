<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\NotificationAudience;
use App\Http\Controllers\Api\ApiController;
use App\Models\Plan;
use App\Models\PriceLocation;
use App\Models\PriceZone;
use App\Models\PriceZoneArea;
use App\Services\AdminAuditor;
use App\Services\PlanPricing;
use App\Services\PlanSettings;
use App\Support\ApiResponse;
use App\Support\IndiaPlaces;
use App\Support\PublicId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → District prices (see App\Services\PlanPricing).
 *
 *  GET  /admin/price-zones                 the zones, which state / district is in which, every state's districts
 *  PUT  /admin/price-zones                 save all of it (billing.plans)
 *  GET  /admin/price-zones/check           what each plan costs in a state / district
 *  GET  /admin/price-locations             Location check: buyers whose district was unclear, mismatched or changed
 *  PUT  /admin/price-locations/{id}        set a buyer's district by hand, or clear that (billing.plans)
 */
class PriceZoneController extends ApiController
{
    public function __construct(private readonly AdminAuditor $auditor) {}

    public function index(): JsonResponse
    {
        if (! PlanPricing::ready()) {
            return ApiResponse::error('District prices need "php artisan migrate" on the server.', 503);
        }

        return ApiResponse::data($this->payload());
    }

    /**
     * PUT /admin/price-zones — {zones: [{key, name, percent, is_default}],
     * areas: [{state, district ('' = whole state), zone (a zone key)}]}.
     * A zone's key is its id, or any new text for a new one. Zones left out
     * are deleted; their states and districts go back to the default zone.
     */
    public function update(Request $request): JsonResponse
    {
        if (! PlanPricing::ready()) {
            return ApiResponse::error('District prices need "php artisan migrate" on the server.', 503);
        }

        $v = $request->validate([
            'zones' => ['required', 'array', 'min:1', 'max:12'],
            'zones.*.key' => ['required', 'string', 'max:40'],
            'zones.*.name' => ['required', 'string', 'min:2', 'max:40'],
            'zones.*.percent' => ['required', 'integer', 'min:-90', 'max:300'],
            'zones.*.is_default' => ['sometimes', 'boolean'],
            'areas' => ['present', 'array', 'max:2000'],
            'areas.*.state' => ['required', 'string'],
            'areas.*.district' => ['nullable', 'string'],
            'areas.*.zone' => ['required', 'string'],
        ], [
            'zones.*.percent.min' => 'A zone can be at most 90% cheaper.',
            'zones.*.percent.max' => 'A zone can be at most 300% dearer.',
            'zones.*.name.required' => 'Every zone needs a name.',
        ]);

        $keys = array_column($v['zones'], 'key');
        $names = array_map(fn ($n) => mb_strtolower(trim($n)), array_column($v['zones'], 'name'));
        if (count(array_unique($keys)) !== count($keys) || count(array_unique($names)) !== count($names)) {
            throw ValidationException::withMessages(['zones' => ['Two zones have the same name.']]);
        }
        if (count(array_filter($v['zones'], fn ($z) => ! empty($z['is_default']))) !== 1) {
            throw ValidationException::withMessages(['zones' => ['Pick exactly one default zone — for every state and district not placed in another.']]);
        }

        $places = IndiaPlaces::all();
        $areas = [];
        foreach ($v['areas'] as $i => $a) {
            $district = (string) ($a['district'] ?? '');
            if (! isset($places[$a['state']]) || ($district !== '' && ! in_array($district, $places[$a['state']], true))) {
                throw ValidationException::withMessages(["areas.$i" => ["“{$a['state']}".($district !== '' ? " / {$district}" : '').'” is not in the state / district list.']]);
            }
            if (! in_array($a['zone'], $keys, true)) {
                throw ValidationException::withMessages(["areas.$i" => ['That zone is not in the list.']]);
            }
            $areas[$a['state'].'|'.$district] = [$a['state'], $district, $a['zone']];
        }

        $before = $this->summary();
        DB::transaction(function () use ($v, $areas) {
            $ids = [];
            foreach (array_values($v['zones']) as $i => $z) {
                $zone = ctype_digit($z['key']) ? PriceZone::find((int) $z['key']) : null;
                $zone ??= new PriceZone;
                $zone->fill([
                    'name' => trim($z['name']),
                    'percent' => (int) $z['percent'],
                    'is_default' => ! empty($z['is_default']),
                    'sort_order' => $i + 1,
                ])->save();
                $ids[$z['key']] = $zone->id;
            }
            PriceZone::query()->whereNotIn('id', array_values($ids))->delete();

            PriceZoneArea::query()->delete();
            foreach ($areas as [$state, $district, $key]) {
                PriceZoneArea::create(['price_zone_id' => $ids[$key], 'state' => $state, 'district' => $district]);
            }
        });
        PlanPricing::flush();

        $after = $this->summary();
        $this->auditor->log(
            action: 'plans.price_zones',
            summary: 'Updated district prices: '.implode(', ', array_map(fn ($z) => $z['name'].' '.$z['label'], $after['zones'])),
            subjectType: 'PriceZone',
            subjectId: null,
            changes: ['zones' => ['from' => $before, 'to' => $after]],
        );

        return ApiResponse::data($this->payload(), 'District prices saved — live on the website and the app now.');
    }

    /** GET /admin/price-zones/check?state=&district= */
    public function check(Request $request): JsonResponse
    {
        $ctx = PlanPricing::forPlace($request->query('state'), $request->query('district'));

        $out = [];
        foreach (['recruiter' => NotificationAudience::Recruiter, 'jobSeeker' => NotificationAudience::JobSeeker] as $key => $audience) {
            $out[$key] = collect(PlanSettings::catalogue($audience, false, $ctx))
                ->where('is_free', false)
                ->map(fn (array $p) => [
                    'id' => $p['id'],
                    'name' => $p['name'],
                    'price_label' => $p['price_label'],
                    'base_price_label' => PlanSettings::rupees($p['base_price_paise']),
                ])->values()->all();
        }

        return ApiResponse::data(['place' => $ctx, 'plans' => $out]);
    }

    /** GET /admin/price-locations?status=unclear|mismatch|changed|fixed|all&audience=&q= */
    public function locations(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'attention');
        $query = PriceLocation::query()->with(['user:id,name,phone', 'organisation:id,name']);

        match ($status) {
            'unclear', 'mismatch' => $query->where('status', $status)->where('is_override', false),
            'changed' => $query->where('changed_at', '>', now()->subDays(PlanPricing::HOLD_DAYS))->where('is_override', false),
            'fixed' => $query->where('is_override', true),
            'all' => null,
            default => $query->where('is_override', false)->where(fn ($q) => $q
                ->whereIn('status', ['unclear', 'mismatch'])
                ->orWhere('changed_at', '>', now()->subDays(PlanPricing::HOLD_DAYS))),
        };
        if (in_array($request->query('audience'), NotificationAudience::values(), true)) {
            $query->where('audience', $request->query('audience'));
        }
        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn ($w) => $w
                ->where('state', 'like', "%{$q}%")
                ->orWhere('district', 'like', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")));
        }

        $page = $query->latest('updated_at')->paginate(min(100, max(5, (int) $request->query('per_page', 25))));
        $page->setCollection($page->getCollection()->map(fn (PriceLocation $l) => $this->locationRow($l)));

        $counts = [
            'unclear' => PriceLocation::query()->where('status', 'unclear')->where('is_override', false)->count(),
            'mismatch' => PriceLocation::query()->where('status', 'mismatch')->where('is_override', false)->count(),
            'changed' => PriceLocation::query()->where('changed_at', '>', now()->subDays(PlanPricing::HOLD_DAYS))->where('is_override', false)->count(),
            'fixed' => PriceLocation::query()->where('is_override', true)->count(),
        ];

        return response()->json(json_decode(ApiResponse::paginated($page)->getContent(), true) + ['counts' => $counts]);
    }

    /**
     * PUT /admin/price-locations/{id} — {state, district} sets this buyer's
     * district by hand (it then wins over their address and the 90-day
     * rule); {clear: true} goes back to reading their address.
     */
    public function fixLocation(Request $request, int $location): JsonResponse
    {
        $row = PriceLocation::query()->findOrFail($location);
        $v = $request->validate([
            'clear' => ['sometimes', 'boolean'],
            'state' => ['required_unless:clear,true', 'nullable', 'string'],
            'district' => ['nullable', 'string'],
        ]);

        $before = ['state' => $row->state, 'district' => $row->district, 'fixed' => $row->is_override];
        if (! empty($v['clear'])) {
            $row->fill(['is_override' => false, 'source' => 'none', 'note' => null, 'changed_at' => null, 'previous_state' => null, 'previous_district' => null])->save();
            $message = 'Back to reading the address — the price follows it again.';
        } else {
            $places = IndiaPlaces::all();
            $district = $v['district'] ?? null;
            if (! isset($places[$v['state']]) || ($district !== null && $district !== '' && ! in_array($district, $places[$v['state']], true))) {
                throw ValidationException::withMessages(['district' => ['Pick a state and district from the list.']]);
            }
            $row->fill([
                'state' => $v['state'], 'district' => $district ?: null, 'is_override' => true,
                'source' => 'admin', 'status' => 'ok', 'note' => 'Set by an admin.',
                'changed_at' => null, 'previous_state' => null, 'previous_district' => null,
            ])->save();
            $message = 'District set — '.($district ?: $v['state']).' prices apply to this buyer now.';
        }

        $this->auditor->log(
            action: 'plans.price_location',
            summary: 'Price location for '.($row->user?->phone ?? 'user #'.$row->user_id).': '.(! empty($v['clear']) ? 'cleared' : (($row->district ? $row->district.', ' : '').$row->state)),
            subjectType: 'PriceLocation',
            subjectId: (string) $row->id,
            changes: ['location' => ['from' => $before, 'to' => ['state' => $row->state, 'district' => $row->district, 'fixed' => $row->is_override]]],
        );

        return ApiResponse::data($this->locationRow($row->fresh(['user', 'organisation'])), $message);
    }

    // ── helpers ────────────────────────────────────────────────────────

    private function locationRow(PriceLocation $l): array
    {
        $zone = PlanPricing::zoneFor($l->state, $l->district);
        $held = ! $l->is_override && $l->changed_at !== null && $l->changed_at->gt(now()->subDays(PlanPricing::HOLD_DAYS));

        return [
            'id' => $l->id,
            'user' => [
                'id' => PublicId::encode('u', $l->user_id),
                'name' => $l->user?->name,
                'phone' => $l->user?->phone,
            ],
            'audience' => $l->audience,
            'company' => $l->organisation?->name,
            'state' => $l->state,
            'district' => $l->district,
            'zone' => $zone?->name,
            'zone_label' => $zone?->percentLabel(),
            'source' => $l->source,
            'status' => $l->is_override ? 'fixed' : $l->status,
            'note' => $l->note,
            'previous' => $held ? trim(($l->previous_district ? $l->previous_district.', ' : '').$l->previous_state) : null,
            'held_until' => $held ? $l->changed_at->copy()->addDays(PlanPricing::HOLD_DAYS)->format('j M Y') : null,
            'updated_at' => $l->updated_at?->toIso8601String(),
        ];
    }

    private function summary(): array
    {
        $zones = PriceZone::query()->orderBy('sort_order')->get();
        $names = $zones->pluck('name', 'id');

        return [
            'zones' => $zones
                ->map(fn (PriceZone $z) => ['name' => $z->name, 'label' => $z->percentLabel(), 'default' => $z->is_default])->all(),
            'areas' => PriceZoneArea::query()->orderBy('state')->orderBy('district')->get()
                ->map(fn ($a) => $a->state.($a->district !== '' ? ' / '.$a->district : '').' → '.($names[$a->price_zone_id] ?? '?'))->all(),
        ];
    }

    private function payload(): array
    {
        $plans = Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        return [
            'zones' => PriceZone::query()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (PriceZone $z) => [
                    'id' => $z->id, 'name' => $z->name, 'percent' => $z->percent,
                    'is_default' => $z->is_default, 'label' => $z->percentLabel(),
                ])->values()->all(),
            'areas' => PriceZoneArea::query()->orderBy('state')->orderBy('district')->get()
                ->map(fn (PriceZoneArea $a) => ['state' => $a->state, 'district' => $a->district, 'zone_id' => $a->price_zone_id])
                ->values()->all(),
            'states' => IndiaPlaces::all(),
            // To preview what each zone makes of the plans' prices.
            'plans' => $plans->map(fn (Plan $p) => [
                'name' => $p->name, 'audience' => $p->audience, 'price_paise' => $p->price_paise,
            ])->values()->all(),
            'hold_days' => PlanPricing::HOLD_DAYS,
        ];
    }
}
