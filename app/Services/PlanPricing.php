<?php

namespace App\Services;

use App\Enums\NotificationAudience;
use App\Models\Organisation;
use App\Models\Plan;
use App\Models\PriceLocation;
use App\Models\PriceZone;
use App\Models\User;
use App\Support\IndiaPlaces;
use Illuminate\Support\Facades\Schema;

/**
 * District-wise plan prices (Admin → District prices).
 *
 * A few price zones (Metro +20%, Normal, Small city −30%…). Each state is in
 * a zone, and any district can be put in another; a state nobody placed is
 * in the default zone. A buyer pays the plan's price with their district's
 * zone % on it, rounded to the rupee.
 *
 * Where the buyer is comes from what the server already has — never from the
 * request — so the app shows the right price with no release:
 *
 *  - job seeker: the profile's state and district (home_state / home_city),
 *                else a district found in what they typed or their address;
 *  - employer:   the company's city / address, else its latest job's.
 *
 * Addresses are typed by hand, so the district is matched loosely
 * (IndiaPlaces) and checked against the pincode's state:
 *
 *  - district not found  → priced by the state; nothing known at all → the
 *                          default zone, never below its plan price;
 *  - pincode in another state ("mismatch") → the higher of the two;
 *  - district changed    → the higher of the old and new for 90 days, so
 *                          picking a cheaper district does not pay;
 *  - an admin's fix (Location check) wins over all of it.
 *
 * Every buyer's result is kept in `price_locations` — the Location check
 * list shows the unclear and mismatched ones.
 *
 * A pricing context is ['state', 'district', 'zone', 'percent', 'status'].
 */
class PlanPricing
{
    /** Days a change of district keeps the higher price. */
    public const HOLD_DAYS = 90;

    private const CACHE = 'plan-pricing.zones';

    // ── the price ──────────────────────────────────────────────────────

    /** What a buyer in [$ctx] pays for [$plan] (null = nothing known). */
    public static function price(Plan $plan, ?array $ctx): int
    {
        return self::apply($plan->price_paise, self::percentOf($ctx));
    }

    /** [$paise] with [$percent] on it, to the rupee (at least ₹1). */
    public static function apply(int $paise, int $percent): int
    {
        if ($percent === 0 || $paise <= 0) {
            return $paise;
        }

        return max(100, (int) round($paise * (100 + $percent) / 100 / 100) * 100);
    }

    public static function percentOf(?array $ctx): int
    {
        return $ctx['percent'] ?? max(0, self::defaultZone()?->percent ?? 0);
    }

    /** "Hyderabad" — the place a price is for, when it is not the plan's own. */
    public static function area(?array $ctx): ?string
    {
        // Raised for a mismatch or a recent move, it is not that place's
        // price: no place is named then.
        if ($ctx === null || ($ctx['percent'] ?? 0) === 0 || ($ctx['held'] ?? false)) {
            return null;
        }

        return $ctx['district'] ?? $ctx['state'] ?? null;
    }

    // ── zones ──────────────────────────────────────────────────────────

    /** The zone [$district] of [$state] is in (the state's, else the default). */
    public static function zoneFor(?string $state, ?string $district = null): ?PriceZone
    {
        $z = self::zones();
        if ($z === null) {
            return null;
        }
        if ($state !== null) {
            $id = ($district !== null ? ($z['areas'][$state.'|'.$district] ?? null) : null)
                ?? ($z['areas'][$state.'|'] ?? null);
            if ($id !== null && isset($z['zones'][$id])) {
                return $z['zones'][$id];
            }
        }

        return self::defaultZone();
    }

    public static function defaultZone(): ?PriceZone
    {
        $z = self::zones();
        if ($z === null) {
            return null;
        }

        return collect($z['zones'])->firstWhere('is_default', true) ?? collect($z['zones'])->first();
    }

    /** Forget the zones read this request (after an admin saves them). */
    public static function flush(): void
    {
        app()->forgetInstance(self::CACHE);
    }

    /** @return array{zones: array<int, PriceZone>, areas: array<string, int>}|null */
    private static function zones(): ?array
    {
        $app = app();
        if (! $app->bound(self::CACHE)) {
            $data = null;
            if (Schema::hasTable('price_zones')) {
                $data = [
                    'zones' => PriceZone::query()->orderBy('sort_order')->orderBy('id')->get()->keyBy('id')->all(),
                    'areas' => \App\Models\PriceZoneArea::query()->get()
                        ->mapWithKeys(fn ($a) => [$a->state.'|'.$a->district => $a->price_zone_id])->all(),
                ];
            }
            $app->instance(self::CACHE, $data);
        }

        return $app->make(self::CACHE);
    }

    public static function ready(): bool
    {
        return self::zones() !== null;
    }

    // ── where a buyer is ───────────────────────────────────────────────

    /**
     * The pricing context for [$user] buying on [$audience] (for an employer,
     * for company [$organisationId]); null when there is nothing to go on.
     */
    public static function forUser(?User $user, NotificationAudience $audience, ?int $organisationId = null): ?array
    {
        if ($user === null || ! self::ready()) {
            return null;
        }

        $orgKey = 0;
        if ($audience === NotificationAudience::Recruiter) {
            $org = $organisationId !== null
                ? $user->organisations()->find($organisationId)
                : $user->organisations()->orderBy('id')->first();
            $orgKey = $org?->id ?? 0;
            $found = self::findCompany($user, $org);
        } else {
            $found = self::findSeeker($user);
        }

        $row = PriceLocation::query()
            ->where('user_id', $user->id)->where('audience', $audience->value)->where('organisation_id', $orgKey)
            ->first();

        if ($row?->is_override) {
            $zone = self::zoneFor($row->state, $row->district);

            return self::context($row->state, $row->district, $zone?->percent ?? 0, 'ok');
        }

        if ($found === null) {
            return null;   // no profile / company on this side yet
        }

        $row = self::remember($row, $user, $audience, $orgKey, $found);

        // The zone of where they are; unclear places never below the plan price.
        $percent = self::zoneFor($found['state'], $found['district'])?->percent ?? 0;
        if ($found['state'] === null) {
            $percent = max(0, $percent);
        }
        // Pincode in another state: the higher of the two.
        if ($found['status'] === 'mismatch' && $found['pin_state'] !== null) {
            $percent = max($percent, self::zoneFor($found['pin_state'])?->percent ?? 0);
        }
        // Moved in the last 90 days: the higher of before and now.
        if ($row->changed_at !== null && $row->changed_at->gt(now()->subDays(self::HOLD_DAYS)) && $row->previous_state !== null) {
            $percent = max($percent, self::zoneFor($row->previous_state, $row->previous_district)?->percent ?? 0);
        }

        return self::context($found['state'], $found['district'], $percent, $found['status']);
    }

    public static function forSeeker(User $user): ?array
    {
        return self::forUser($user, NotificationAudience::JobSeeker);
    }

    /**
     * Whether a job seeker's home is known exactly: a state and a district
     * from the lists on the profile, or a district an admin set by hand.
     * Without it a paid plan is not sold (see PaymentController::store).
     */
    public static function seekerHomeKnown(User $user): bool
    {
        $p = $user->candidateProfile()->first();
        if ($p !== null && IndiaPlaces::isState($p->home_state)
            && in_array($p->home_city, config("options.state_cities.{$p->home_state}", []), true)) {
            return true;
        }

        return self::ready() && PriceLocation::query()
            ->where('user_id', $user->id)->where('audience', NotificationAudience::JobSeeker->value)
            ->where('is_override', true)->exists();
    }

    /** A context for a place typed in the admin price check. */
    public static function forPlace(?string $state, ?string $district): ?array
    {
        $state = IndiaPlaces::state($state);
        if ($state === null) {
            return null;
        }
        $district = $district !== null && $district !== '' ? (IndiaPlaces::district($district, $state)[1] ?? null) : null;

        return self::context($state, $district, self::zoneFor($state, $district)?->percent ?? 0, 'ok');
    }

    private static function context(?string $state, ?string $district, int $percent, string $status): array
    {
        $zone = self::zoneFor($state, $district);

        return [
            'state' => $state,
            'district' => $district,
            'zone' => $zone?->name,
            'percent' => $percent,
            'status' => $status,
            // Higher than the place's own zone (mismatch / 90-day rule).
            'held' => $percent !== ($zone?->percent ?? 0),
        ];
    }

    /** @return array{state: ?string, district: ?string, source: string, status: string, note: ?string, pin_state: ?string}|null */
    private static function findSeeker(User $user): ?array
    {
        $p = $user->candidateProfile()->first();
        if ($p === null) {
            return null;
        }

        $state = IndiaPlaces::state($p->home_state);
        $pinState = IndiaPlaces::stateOfPincode($p->home_pincode);
        $source = 'list';
        $hit = $p->home_city ? IndiaPlaces::district($p->home_city, $state) : null;
        if ($hit === null && $p->home_city) {
            $hit = IndiaPlaces::district($p->home_city, $pinState) ?? ($state === null ? IndiaPlaces::district($p->home_city) : null);
            $source = 'matched';
        }
        if ($hit === null && $p->address) {
            $hit = IndiaPlaces::district($p->address, $state ?? $pinState);
            $source = 'matched';
        }

        return self::verdict($hit, $state, $pinState, $source, 'home');
    }

    private static function findCompany(User $user, ?Organisation $org): ?array
    {
        $jobs = $user->jobPostings()->getQuery()
            ->when($org !== null, fn ($q) => $q->where('organisation_id', $org->id))
            ->whereNotNull('city')
            ->latest('updated_at');
        $job = $jobs->first();

        if ($org === null && $job === null) {
            return null;
        }

        $pinState = IndiaPlaces::stateOfPincode($org?->pincode) ?? IndiaPlaces::stateOfPincode($job?->pincode);
        $hit = null;
        $source = 'matched';
        if ($org !== null && $org->state && $org->city && IndiaPlaces::isState($org->state)
            && in_array($org->city, config("options.state_cities.{$org->state}", []), true)) {
            // Picked from the lists: nothing to guess.
            $hit = [$org->state, $org->city];
            $source = 'list';
        } elseif ($org !== null) {
            $hit = ($org->city ? (IndiaPlaces::district($org->city, $pinState) ?? IndiaPlaces::district($org->city)) : null)
                ?? ($org->address ? (IndiaPlaces::district($org->address, $pinState) ?? IndiaPlaces::district($org->address)) : null);
        }
        if ($hit === null && $job !== null) {
            $jobState = IndiaPlaces::state($job->state);
            $hit = IndiaPlaces::district($job->city, $jobState) ?? ($jobState === null ? IndiaPlaces::district($job->city) : null);
            $source = 'job';
            $pinState ??= $jobState;
        }

        return self::verdict($hit, null, $pinState, $source, 'company');
    }

    /** How sure we are of [$hit], against the state given and the pincode's. */
    private static function verdict(?array $hit, ?string $state, ?string $pinState, string $source, string $what): array
    {
        if ($hit !== null) {
            [$s, $d] = $hit;
            $mismatch = ($pinState !== null && $pinState !== $s) || ($state !== null && $state !== $s);

            return [
                'state' => $s, 'district' => $d, 'source' => $source, 'pin_state' => $pinState ?? $state,
                'status' => $mismatch ? 'mismatch' : 'ok',
                'note' => $mismatch ? "District {$d} is in {$s}, but the {$what} ".($pinState !== null && $pinState !== $s ? "pincode is in {$pinState}" : "state says {$state}").'.' : null,
            ];
        }

        $s = $state ?? $pinState;

        return [
            'state' => $s, 'district' => null, 'source' => $s === null ? 'none' : ($state !== null ? 'list' : 'pincode'),
            'pin_state' => $pinState, 'status' => 'unclear',
            'note' => $s === null ? "No district or pincode in the {$what} address." : "District not found in the {$what} address — priced by the state ({$s}).",
        ];
    }

    /** Keeps where this buyer was priced, and the place before when it changes. */
    private static function remember(?PriceLocation $row, User $user, NotificationAudience $audience, int $orgKey, array $found): PriceLocation
    {
        $next = [
            'state' => $found['state'], 'district' => $found['district'], 'source' => $found['source'],
            'status' => $found['status'], 'note' => $found['note'],
        ];

        if ($row === null) {
            return PriceLocation::create($next + [
                'user_id' => $user->id, 'audience' => $audience->value, 'organisation_id' => $orgKey,
            ]);
        }

        $moved = $row->state !== $found['state'] || $row->district !== $found['district'];
        if ($moved && $row->state !== null) {
            $next += ['previous_state' => $row->state, 'previous_district' => $row->district, 'changed_at' => now()];
        }
        $row->fill($next);
        if ($row->isDirty()) {
            $row->save();
        }

        return $row;
    }
}
