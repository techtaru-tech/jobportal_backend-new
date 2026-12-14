<?php

use App\Support\IndiaPlaces;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Job seekers saved before state and district were picked from the lists
 * (a GPS city alone, a typed address): fills the listed state and district
 * where they can be read without doubt, so a paid plan is not refused to
 * them for a location they already gave. Profiles already on the lists, and
 * ones nothing certain can be read from, are left as they are.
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
                    $state = IndiaPlaces::state($p->home_state) ?? IndiaPlaces::stateOfPincode($p->home_pincode);
                    $hit = null;
                    foreach ([$p->home_city, $p->address] as $text) {
                        if (blank($text)) {
                            continue;
                        }
                        $hit = IndiaPlaces::district($text, $state) ?? ($state === null ? IndiaPlaces::district($text) : null);
                        if ($hit !== null) {
                            break;
                        }
                    }
                    if ($hit !== null) {
                        DB::table('candidate_profiles')->where('id', $p->id)
                            ->update(['home_state' => $hit[0], 'home_city' => $hit[1]]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: only blanks and unlisted spellings were filled in.
    }
};
