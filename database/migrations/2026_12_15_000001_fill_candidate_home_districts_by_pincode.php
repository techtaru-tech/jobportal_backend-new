<?php

use App\Support\IndiaPlaces;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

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
    }

    public function down(): void
    {
        // Nothing to undo: only districts that were not on the lists were filled in.
    }
};
