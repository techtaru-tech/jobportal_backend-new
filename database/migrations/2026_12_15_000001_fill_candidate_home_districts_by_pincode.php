<?php

use App\Support\IndiaPlaces;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Job seekers whose home district is still not on the lists — a village or a
 * taluk town ("Pollachi") the name matching could not place — get the state
 * and district their pincode lies in (India Post), through the same
 * IndiaPlaces::resolve the map pick uses. Profiles already on the lists,
 * and ones with nothing to go on, are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lists = config('options.state_cities', []);

        DB::table('candidate_profiles')
            ->select(['id', 'home_state', 'home_city', 'home_pincode', 'address'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($lists) {
                foreach ($rows as $p) {
                    if ($p->home_state && in_array($p->home_city, $lists[$p->home_state] ?? [], true)) {
                        continue;
                    }
                    [$state, $district] = IndiaPlaces::resolve([
                        'city' => $p->home_city,
                        'state' => $p->home_state,
                        'address' => $p->address,
                        'pincode' => $p->home_pincode,
                    ]);
                    if ($state !== '' && $district !== '') {
                        DB::table('candidate_profiles')->where('id', $p->id)
                            ->update(['home_state' => $state, 'home_city' => $district]);
                    }
                }
            });

        $this->priceWithoutHold();
    }

    /**
     * A district this backfill (or the one before it) filled in is the same
     * place made clear, not a move: the job seeker's price record takes it
     * as is, so the 90-day "higher of before and after" hold does not start
     * — and one it already started for that alone is lifted.
     */
    private function priceWithoutHold(): void
    {
        if (! Schema::hasTable('price_locations')) {
            return;
        }
        $lists = config('options.state_cities', []);

        DB::table('price_locations as l')
            ->join('candidate_profiles as p', 'p.user_id', '=', 'l.user_id')
            ->where('l.audience', 'jobSeeker')->where('l.is_override', false)
            ->select(['l.id', 'l.state', 'l.district', 'l.previous_state', 'l.previous_district', 'l.changed_at', 'p.home_state', 'p.home_city'])
            ->orderBy('l.id')
            ->chunkById(500, function ($rows) use ($lists) {
                foreach ($rows as $r) {
                    $listed = $r->home_state && in_array($r->home_city, $lists[$r->home_state] ?? [], true);
                    if ($r->district === null && $listed && $r->state === $r->home_state) {
                        DB::table('price_locations')->where('id', $r->id)->update([
                            'district' => $r->home_city, 'source' => 'list', 'status' => 'ok', 'note' => null,
                        ]);
                    } elseif ($r->previous_state !== null && $r->previous_state === $r->state && $r->previous_district === null
                        && $r->changed_at !== null && $r->changed_at >= '2026-12-14') {
                        DB::table('price_locations')->where('id', $r->id)->update([
                            'previous_state' => null, 'previous_district' => null, 'changed_at' => null,
                        ]);
                    }
                }
            }, 'l.id', 'id');
    }

    public function down(): void
    {
        // Nothing to undo: only districts that were not on the lists were filled in.
    }
};
