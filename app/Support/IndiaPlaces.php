<?php

namespace App\Support;

/**
 * India's states and districts (config/india_locations.php — the same list
 * the profile and job forms pick from), and finding one in what a person
 * typed: "Bangalore", "bengaluru urban", "Hanamkonda", "Near bus stand,
 * Jagtial, Telangana 505327".
 */
class IndiaPlaces
{
    /** Old and short names for the same place. */
    private const ALIASES = [
        'bangalore' => 'bengaluru', 'bombay' => 'mumbai', 'calcutta' => 'kolkata', 'madras' => 'chennai',
        'gurgaon' => 'gurugram', 'poona' => 'pune', 'mysore' => 'mysuru', 'trivandrum' => 'thiruvananthapuram',
        'cochin' => 'kochi', 'ernakulam' => 'ernakulam', 'baroda' => 'vadodara', 'allahabad' => 'prayagraj',
        'vizag' => 'visakhapatnam', 'hanamkonda' => 'hanumakonda', 'orissa' => 'odisha', 'pondicherry' => 'puducherry',
        'uttaranchal' => 'uttarakhand', 'nct of delhi' => 'delhi', 'belgaum' => 'belagavi', 'bellary' => 'ballari',
        'gulbarga' => 'kalaburagi', 'shimoga' => 'shivamogga', 'tumkur' => 'tumakuru', 'mangalore' => 'mangaluru',
        'hubli' => 'hubballi', 'bijapur' => 'vijayapura', 'cuttack' => 'cuttack',
        'kanpur' => 'kanpur nagar', 'thane' => 'thane',
        // Tamil Nadu: the spellings phones, people and India Post use
        'trichy' => 'tiruchirappalli', 'tiruchchirappalli' => 'tiruchirappalli', 'thiruchirappalli' => 'tiruchirappalli',
        'tuticorin' => 'thoothukudi', 'tanjore' => 'thanjavur', 'kovai' => 'coimbatore', 'kanniyakumari' => 'kanyakumari',
        'the nilgiris' => 'nilgiris', 'sivagangai' => 'sivaganga', 'kancheepuram' => 'kanchipuram',
        'thiruvallur' => 'tiruvallur', 'thiruvarur' => 'tiruvarur', 'thiruvannamalai' => 'tiruvannamalai',
        'villupuram' => 'viluppuram', 'tirupur' => 'tiruppur', 'thirunelveli' => 'tirunelveli',
        'tirupattur' => 'tirupathur', 'pudukottai' => 'pudukkottai', 'nagappattinam' => 'nagapattinam',
        // India Post's district names for districts since renamed or spelt otherwise
        'y s r' => 'kadapa', 'ysr' => 'kadapa', 'ysr kadapa' => 'kadapa', 'karimganj' => 'sribhumi',
        's a s nagar' => 'mohali', 'sas nagar' => 'mohali', 'purbi champaran' => 'east champaran',
        'pashchim champaran' => 'west champaran', 'jangoan' => 'jangaon', 'chhotaudepur' => 'chhota udaipur',
        'kachchh' => 'kutch', 'dohad' => 'dahod', 'baleshwar' => 'balasore', 'osmanabad' => 'dharashiv',
        'shahid bhagat singh nagar' => 'shaheed bhagat singh nagar', 'leh ladakh' => 'leh', 'sonepur' => 'subarnapur',
        'ahmednagar' => 'ahilyanagar', 'hoshangabad' => 'narmadapuram', 'east nimar' => 'khandwa',
        'medinipur west' => 'paschim medinipur', 'medinipur east' => 'purba medinipur', 'saiha' => 'siaha',
        'ganganagar' => 'sri ganganagar', 'kheri' => 'lakhimpur kheri', 'paraganas south' => 'south parganas',
        'paraganas north' => 'north parganas', 'dinajpur uttar' => 'uttar dinajpur', 'dinajpur dakshin' => 'dakshin dinajpur',
    ];

    /**
     * The state of a pincode, from its first digits (India Post circles).
     * Only where the digits name one state; null otherwise.
     */
    private const PIN_STATES = [
        // three digits first: they override the two-digit ranges below
        '194' => 'Ladakh', '403' => 'Goa', '737' => 'Sikkim', '744' => 'Andaman and Nicobar Islands',
        '246' => 'Uttarakhand', '248' => 'Uttarakhand', '249' => 'Uttarakhand', '263' => 'Uttarakhand',
        '790' => 'Arunachal Pradesh', '791' => 'Arunachal Pradesh', '792' => 'Arunachal Pradesh',
        '793' => 'Meghalaya', '794' => 'Meghalaya', '795' => 'Manipur', '796' => 'Mizoram',
        '797' => 'Nagaland', '798' => 'Nagaland', '799' => 'Tripura',
        '814' => 'Jharkhand', '815' => 'Jharkhand', '816' => 'Jharkhand', '822' => 'Jharkhand',
        '825' => 'Jharkhand', '826' => 'Jharkhand', '827' => 'Jharkhand', '828' => 'Jharkhand', '829' => 'Jharkhand',
        '831' => 'Jharkhand', '832' => 'Jharkhand', '833' => 'Jharkhand', '834' => 'Jharkhand', '835' => 'Jharkhand',
        // ranges shared with another state: no answer
        '160' => null, '244' => null, '247' => null, '262' => null, '605' => null, '396' => null, '682' => null,
        // two digits
        '11' => 'Delhi', '12' => 'Haryana', '13' => 'Haryana', '14' => 'Punjab', '15' => 'Punjab',
        '17' => 'Himachal Pradesh', '18' => 'Jammu and Kashmir', '19' => 'Jammu and Kashmir',
        '20' => 'Uttar Pradesh', '21' => 'Uttar Pradesh', '22' => 'Uttar Pradesh', '23' => 'Uttar Pradesh',
        '24' => 'Uttar Pradesh', '25' => 'Uttar Pradesh', '26' => 'Uttar Pradesh', '27' => 'Uttar Pradesh', '28' => 'Uttar Pradesh',
        '30' => 'Rajasthan', '31' => 'Rajasthan', '32' => 'Rajasthan', '33' => 'Rajasthan', '34' => 'Rajasthan',
        '36' => 'Gujarat', '37' => 'Gujarat', '38' => 'Gujarat', '39' => 'Gujarat',
        '40' => 'Maharashtra', '41' => 'Maharashtra', '42' => 'Maharashtra', '43' => 'Maharashtra', '44' => 'Maharashtra',
        '45' => 'Madhya Pradesh', '46' => 'Madhya Pradesh', '47' => 'Madhya Pradesh', '48' => 'Madhya Pradesh',
        '49' => 'Chhattisgarh', '50' => 'Telangana', '51' => 'Andhra Pradesh', '52' => 'Andhra Pradesh', '53' => 'Andhra Pradesh',
        '56' => 'Karnataka', '57' => 'Karnataka', '58' => 'Karnataka', '59' => 'Karnataka',
        '60' => 'Tamil Nadu', '61' => 'Tamil Nadu', '62' => 'Tamil Nadu', '63' => 'Tamil Nadu', '64' => 'Tamil Nadu',
        '67' => 'Kerala', '68' => 'Kerala', '69' => 'Kerala',
        '70' => 'West Bengal', '71' => 'West Bengal', '72' => 'West Bengal', '73' => 'West Bengal', '74' => 'West Bengal',
        '75' => 'Odisha', '76' => 'Odisha', '77' => 'Odisha', '78' => 'Assam',
        '80' => 'Bihar', '81' => 'Bihar', '82' => 'Bihar', '83' => 'Bihar', '84' => 'Bihar', '85' => 'Bihar',
    ];

    /** @return array<string, array<int, string>> state => its districts */
    public static function all(): array
    {
        return config('options.state_cities', []);
    }

    public static function isState(?string $state): bool
    {
        return $state !== null && isset(self::all()[$state]);
    }

    /** The state as the list spells it ("telangana" → "Telangana"), or null. */
    public static function state(?string $text): ?string
    {
        $key = self::key($text);
        if ($key === '') {
            return null;
        }
        foreach (array_keys(self::all()) as $state) {
            if (self::key($state) === $key) {
                return $state;
            }
        }

        return null;
    }

    public static function stateOfPincode(?string $pincode): ?string
    {
        $pin = preg_replace('/\D/', '', (string) $pincode);
        if (strlen($pin) !== 6 || $pin[0] === '0') {
            return null;
        }
        if (self::districtOfPincode($pin) !== null) {
            // A pincode across a state border (46 of them, e.g. 110025 Delhi
            // and Uttar Pradesh) names no one state.
            $states = self::statesOfPincode($pin);

            return count($states) === 1 ? $states[0] : null;
        }
        $three = substr($pin, 0, 3);
        if (array_key_exists($three, self::PIN_STATES)) {
            return self::PIN_STATES[$three];
        }

        return self::PIN_STATES[substr($pin, 0, 2)] ?? null;
    }

    /**
     * The listed [state, district] for what a map pick or GPS fix named —
     * keys city, district, state, address, pincode, any of them blank. In
     * order: the city or district itself on the list (a listed city such as
     * Hosur stays itself) unless the pincode puts it in another state; the
     * pincode's district (a village, a taluk town); a district named in the
     * address or a near spelling. District is '' when nothing fits, state
     * '' when even that is unknown.
     *
     * @param  array<string, string|null>  $place
     * @return array{0: string, 1: string}
     */
    public static function resolve(array $place): array
    {
        $v = $place;
        // The pincode's district, from India Post's directory: right for a
        // village or a taluk town ("Pollachi", "Bagalur") that the geocoder
        // names but the district list does not.
        $byPin = self::districtOfPincode($v['pincode'] ?? null);
        $pinStates = $byPin !== null ? self::statesOfPincode((string) $v['pincode']) : [];
        $state = self::state($v['state'] ?? null) ?? self::stateOfPincode($v['pincode'] ?? null);

        // 1. The city or district named exactly (or by another name for it)
        //    on the list — a listed city such as Hosur stays itself.
        $hit = null;
        foreach (['city', 'district'] as $field) {
            if (filled($v[$field] ?? null) && ($hit = self::district($v[$field], $state, strict: true)) !== null) {
                break;
            }
        }
        // ...unless the pincode puts the place in another state.
        if ($hit !== null && $pinStates !== [] && ! in_array($hit[0], $pinStates, true)) {
            $hit = null;
        }
        // 2. The pincode's district. A pincode that spans districts
        //    (505467: Siddipet and Karimnagar) is settled by the names the
        //    pick gave — a village or mandal that is one of its post offices,
        //    or one of its districts named in the address — and only then by
        //    where most of its post offices are.
        //    Too evenly split to say: left for the address below, or blank
        //    for the person to pick, rather than guessed.
        if ($hit === null && $byPin !== null) {
            $hit = self::sharedPincodeDistrict((string) $v['pincode'], $v, $state)
                ?? (($state === null || $byPin[0] === $state) ? $byPin : null);
            if ($hit !== null && $hit[1] === '') {
                $state ??= $hit[0];
                $hit = null;
            }
        }
        // 3. A district named inside the address, or a near spelling.
        if ($hit === null) {
            foreach (['city', 'district', 'address'] as $field) {
                $text = $v[$field] ?? null;
                if (blank($text)) {
                    continue;
                }
                $hit = self::district($text, $state) ?? ($state === null ? self::district($text) : null);
                if ($hit !== null) {
                    break;
                }
            }
        }

        return [$hit[0] ?? ($state ?? ''), $hit[1] ?? ''];
    }

    /**
     * For a pincode that spans districts, the one the place's own names
     * point to: a post office of that pincode named in its city, district
     * or address (the longest such name wins), else one of its districts
     * named there, else the one with at least two in three of its post
     * offices. Null for a pincode in one district; [state, ''] when it is
     * too evenly split to say.
     *
     * @param  array<string, string|null>  $place
     * @return array{0: string, 1: string}|null
     */
    private static function sharedPincodeDistrict(string $pincode, array $place, ?string $state = null): ?array
    {
        self::$shared ??= require resource_path('data/india_pincodes_shared.php');
        $pin = preg_replace('/\D/', '', $pincode);
        $options = self::$shared[$pin] ?? null;
        if ($options === null) {
            return null;
        }
        // Only the districts in the state the place is in.
        if ($state !== null) {
            $options = array_filter($options, fn ($sd) => str_starts_with($sd, $state.'|'), ARRAY_FILTER_USE_KEY);
            if ($options === []) {
                return null;
            }
            if (count($options) === 1) {
                return explode('|', array_key_first($options), 2);
            }
        }

        $words = ' '.self::plain(implode(' ', array_filter([$place['city'] ?? '', $place['district'] ?? '', $place['address'] ?? '']))).' ';
        $best = null;
        foreach ($options as $sd => $offices) {
            foreach (explode('|', $offices) as $office) {
                if (mb_strlen($office) >= 4 && str_contains($words, ' '.$office.' ')
                    && ($best === null || mb_strlen($office) > $best[1])) {
                    $best = [$sd, mb_strlen($office)];
                }
            }
        }
        if ($best === null) {
            foreach (array_keys($options) as $sd) {
                [, $district] = explode('|', $sd, 2);
                if (str_contains($words, ' '.self::plain($district).' ')) {
                    $best = [$sd, 0];
                    break;
                }
            }
        }

        if ($best !== null) {
            return explode('|', $best[0], 2);
        }

        // Nothing named: the district with most of its post offices, only
        // when that is at least two in three of them.
        $counts = array_map(fn ($offices) => substr_count($offices, '|') + 1, $options);
        arsort($counts);
        $top = array_key_first($counts);
        [$state] = explode('|', $top, 2);

        return $counts[$top] * 3 >= array_sum($counts) * 2 ? explode('|', $top, 2) : [$state, ''];
    }

    /**
     * Every state a pincode's post offices are in (one for all but 46).
     *
     * @return list<string>
     */
    private static function statesOfPincode(string $pincode): array
    {
        self::$shared ??= require resource_path('data/india_pincodes_shared.php');
        $pin = preg_replace('/\D/', '', $pincode);
        if (isset(self::$shared[$pin])) {
            return array_values(array_unique(array_map(fn ($sd) => explode('|', $sd, 2)[0], array_keys(self::$shared[$pin]))));
        }
        $one = self::districtOfPincode($pin);

        return $one === null ? [] : [$one[0]];
    }

    /** @var array<string, array<string, string>>|null pincode => "State|District" => "office|office" */
    private static ?array $shared = null;

    /** @var array<string, array{0: string, 1: string}>|null pincode => [state, district] */
    private static ?array $pins = null;

    /**
     * The listed [state, district] a pincode lies in, from India Post's
     * directory (resources/data/india_pincodes.php) — what places a village
     * or a taluk town that is not itself on the district list. Null for a
     * pincode the directory does not have.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function districtOfPincode(?string $pincode): ?array
    {
        $pin = preg_replace('/\D/', '', (string) $pincode);
        if (strlen($pin) !== 6) {
            return null;
        }
        if (self::$pins === null) {
            self::$pins = [];
            foreach (require resource_path('data/india_pincodes.php') as $state => $districts) {
                foreach ($districts as $district => $list) {
                    foreach (explode(',', $list) as $p) {
                        self::$pins[$p] = [$state, $district];
                    }
                }
            }
        }

        return self::$pins[$pin] ?? null;
    }

    /**
     * The district [$text] names, as [state, district] from the list —
     * in [$state] when given. Tries, in order: the exact name, the name
     * loosely ("Bangalore" → Bengaluru), a district named inside a longer
     * address, then a near spelling (one or two letters off). Null when
     * nothing matches or two states' districts match equally. [$strict]
     * stops after the first two: the name itself, never a guess.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function district(?string $text, ?string $state = null, bool $strict = false): ?array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }
        $places = self::all();
        if ($state !== null) {
            $places = isset($places[$state]) ? [$state => $places[$state]] : [];
        }

        // 1. exactly as listed
        $lower = mb_strtolower($text);
        $hits = [];
        foreach ($places as $s => $districts) {
            foreach ($districts as $d) {
                if (mb_strtolower($d) === $lower) {
                    $hits[] = [$s, $d];
                }
            }
        }
        if (count($hits) === 1) {
            return $hits[0];
        }

        // 2. loosely: "Bengaluru Urban district" = "Bangalore" = Bengaluru
        $key = self::key($text);
        if ($key !== '') {
            $hits = [];
            foreach ($places as $s => $districts) {
                $best = null;
                foreach ($districts as $d) {
                    if (self::key($d) === $key && ($best === null || mb_strlen($d) < mb_strlen($best))) {
                        $best = $d;
                    }
                }
                if ($best !== null) {
                    $hits[] = [$s, $best];
                }
            }
            if (count($hits) === 1) {
                return $hits[0];
            }
            if (count($hits) > 1) {
                return null;
            }
        }
        if ($strict) {
            return null;
        }

        // 3. a district named inside an address ("…, Jagtial, Telangana")
        $words = ' '.self::plain($text).' ';
        $hits = [];
        foreach ($places as $s => $districts) {
            foreach ($districts as $d) {
                $name = self::plain($d);
                if (mb_strlen($name) >= 4 && str_contains($words, ' '.$name.' ')) {
                    $hits[] = [$s, $d, mb_strlen($name)];
                }
            }
        }
        if ($hits !== []) {
            usort($hits, fn ($a, $b) => $b[2] <=> $a[2]);
            $longest = array_values(array_filter($hits, fn ($h) => $h[2] === $hits[0][2]));
            $states = array_unique(array_column($longest, 0));

            return count($states) === 1 ? [$longest[0][0], $longest[0][1]] : null;
        }

        // 4. a near spelling ("Hydrabad"), only for a short name typed alone
        if ($key !== '' && mb_strlen($key) >= 5 && substr_count($key, ' ') <= 2) {
            $hits = [];
            foreach ($places as $s => $districts) {
                foreach ($districts as $d) {
                    $dist = levenshtein($key, self::key($d));
                    if ($dist <= (mb_strlen($key) >= 8 ? 2 : 1)) {
                        $hits[] = [$s, $d, $dist];
                    }
                }
            }
            if ($hits !== []) {
                usort($hits, fn ($a, $b) => $a[2] <=> $b[2]);
                $closest = array_values(array_filter($hits, fn ($h) => $h[2] === $hits[0][2]));
                if (count(array_unique(array_column($closest, 0))) !== 1) {
                    return null;
                }
                usort($closest, fn ($x, $y) => mb_strlen($x[1]) <=> mb_strlen($y[1]));

                return [$closest[0][0], $closest[0][1]];
            }
        }

        return null;
    }

    /** Lowercase letters and single spaces. */
    private static function plain(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]+/', ' ', mb_strtolower($text))));
    }

    /** The loose form names are compared in: no "district", "urban", aliases applied. */
    private static function key(?string $text): string
    {
        $name = self::plain((string) $text);
        $name = preg_replace('/\b(district|dist|city|urban|rural|mandal|tehsil|taluka?|metropolitan|region)\b/', ' ', $name);
        $name = trim(preg_replace('/\s+/', ' ', $name));

        return self::ALIASES[$name] ?? $name;
    }
}
