<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\Organisation;
use App\Models\PaymentOrder;
use App\Models\Plan;
use App\Models\PriceLocation;
use App\Models\PriceZone;
use App\Support\IndiaPlaces;
use App\Support\PublicId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * District prices (Admin → District prices): zones of a %, each state and
 * any district placed in one. Addresses typed by hand still find their
 * district; unclear, mismatched or changed ones never get a cheaper price.
 */
class DistrictPricingTest extends TestCase
{
    use RefreshDatabase;

    /** Metro +20%, Normal 0 (default), Small −30%; Telangana small, Hyderabad metro. */
    private function zones(array $extraAreas = []): void
    {
        $this->actingAsAdmin();
        $z = PriceZone::query()->orderBy('sort_order')->get()->keyBy('name');
        $this->putJson("{$this->api}/admin/price-zones", [
            'zones' => [
                ['key' => (string) $z['Metro']->id, 'name' => 'Metro', 'percent' => 20],
                ['key' => (string) $z['Normal']->id, 'name' => 'Normal', 'percent' => 0, 'is_default' => true],
                ['key' => (string) $z['Small city']->id, 'name' => 'Small city', 'percent' => -30],
            ],
            'areas' => array_merge([
                ['state' => 'Telangana', 'district' => '', 'zone' => (string) $z['Small city']->id],
                ['state' => 'Telangana', 'district' => 'Hyderabad', 'zone' => (string) $z['Metro']->id],
                ['state' => 'Karnataka', 'district' => 'Bengaluru', 'zone' => (string) $z['Metro']->id],
            ], $extraAreas),
        ])->assertOk();
    }

    private function seekerPrice(): int
    {
        return $this->getJson("{$this->api}/subscription")->assertOk()->json('data.plans.jobSeeker.1.price_paise');
    }

    public function test_finds_the_district_in_what_people_type(): void
    {
        $this->assertSame(['Karnataka', 'Bengaluru'], IndiaPlaces::district('Bangalore'));
        $this->assertSame(['Karnataka', 'Bengaluru Urban'], IndiaPlaces::district('Bengaluru Urban'));
        $this->assertSame(['Telangana', 'Hanumakonda'], IndiaPlaces::district('hanamkonda'));
        $this->assertSame(['Telangana', 'Hyderabad'], IndiaPlaces::district('Hydrabad'));            // typo
        $this->assertSame(['Telangana', 'Jagtial'], IndiaPlaces::district('H.No 4-12, near bus stand, Jagtial, Telangana 505327'));
        $this->assertNull(IndiaPlaces::district('Near the temple'));
        $this->assertSame('Telangana', IndiaPlaces::stateOfPincode('505327'));
        $this->assertSame('Delhi', IndiaPlaces::stateOfPincode('110001'));
        $this->assertNull(IndiaPlaces::stateOfPincode('12'));
    }

    public function test_job_seeker_pays_their_districts_zone_price(): void
    {
        $this->zones();
        $pro = Plan::where('code', 'seeker_pro')->firstOrFail()->price_paise;   // ₹99

        $seeker = $this->actingAsCandidate(['home_state' => 'Telangana', 'home_city' => 'Hyderabad', 'home_pincode' => '500001']);
        $plan = $this->getJson("{$this->api}/subscription")->json('data.plans.jobSeeker.1');
        $this->assertSame((int) round($pro * 1.2 / 100) * 100, $plan['price_paise']);
        $this->assertSame('Hyderabad', $plan['price_area']);

        $order = $this->postJson("{$this->api}/payments/orders", ['audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'method' => 'upi'])
            ->assertOk()->json('data.order');
        $this->assertSame($plan['price_paise'], $order['amount_paise']);
        $this->assertSame('Hyderabad', PaymentOrder::query()->latest('id')->first()->meta['price_area']);

        // A new seeker in a Telangana village district: the state's small-city price.
        $this->actingAsCandidate(['home_state' => 'Telangana', 'home_city' => 'Jagtial', 'home_pincode' => '505327']);
        $this->assertSame((int) round($pro * 0.7 / 100) * 100, $this->seekerPrice());

        // Elsewhere (Pune, not placed): the default zone, the plan price.
        $this->actingAsCandidate(['home_state' => 'Maharashtra', 'home_city' => 'Pune', 'home_pincode' => '411001']);
        $this->assertSame($pro, $this->seekerPrice());
    }

    public function test_unclear_or_mismatched_addresses_never_get_a_cheaper_price(): void
    {
        $this->zones();
        $pro = Plan::where('code', 'seeker_pro')->firstOrFail()->price_paise;

        // No address at all: the plan price, and listed for a look.
        $seeker = $this->actingAsCandidate(['home_state' => null, 'home_city' => null, 'home_pincode' => null, 'address' => null]);
        $this->assertSame($pro, $this->seekerPrice());
        $this->assertSame('unclear', PriceLocation::where('user_id', $seeker->id)->value('status'));

        // A cheap Telangana district but a Bengaluru (Karnataka) pincode: the higher of the two.
        $this->actingAsCandidate(['home_state' => 'Telangana', 'home_city' => 'Jagtial', 'home_pincode' => '560001']);
        $this->assertSame($pro, $this->seekerPrice());   // Karnataka state = Normal, not −30%
        $this->assertSame('mismatch', PriceLocation::query()->latest('id')->value('status'));
    }

    public function test_moving_to_a_cheaper_district_keeps_the_higher_price_for_90_days(): void
    {
        $this->zones();
        $pro = Plan::where('code', 'seeker_pro')->firstOrFail()->price_paise;
        $metro = (int) round($pro * 1.2 / 100) * 100;

        $seeker = $this->actingAsCandidate(['home_state' => 'Telangana', 'home_city' => 'Hyderabad', 'home_pincode' => '500001']);
        $this->assertSame($metro, $this->seekerPrice());

        $seeker->candidateProfile->update(['home_city' => 'Jagtial', 'home_pincode' => '505327']);
        $this->assertSame($metro, $this->seekerPrice());           // still the metro price

        $this->travel(91)->days();
        $this->assertSame((int) round($pro * 0.7 / 100) * 100, $this->seekerPrice());
    }

    public function test_employer_is_priced_by_the_company_address_and_an_admin_can_fix_it(): void
    {
        $this->zones();
        $this->setPlan('recruiter_free_jobs', 0);
        $monthly = Plan::where('code', 'recruiter_monthly')->firstOrFail()->price_paise;

        $recruiter = $this->actingAsRecruiter();
        // Typed by hand: no clean city, the district is in the address.
        $org = Organisation::factory()->for($recruiter, 'recruiter')->verified()
            ->create(['city' => 'Banjara Hills', 'address' => 'Road No. 12, Banjara Hills, Hyderabad', 'pincode' => '500034']);
        $job = JobPosting::factory()->forRecruiter($recruiter)->create(['organisation_id' => $org->id, 'posting_status' => 'draft']);
        $jobId = PublicId::encode('j', $job->id);

        $data = $this->getJson("{$this->api}/recruiter/job-plans?job_id={$jobId}")->assertOk()->json('data');
        $metro = (int) round($monthly * 1.2 / 100) * 100;
        $this->assertSame($metro, $data['plans'][0]['price_paise']);
        $this->assertSame($metro, $data['prices']['recruiter_monthly']['district']['1']['price_paise']);
        $this->assertSame('Hyderabad', $data['price_location']['district']);

        $order = $this->postJson("{$this->api}/recruiter/jobs/{$jobId}/orders", [
            'tier' => 'recruiter_monthly', 'reach' => 'district', 'quantity' => 1, 'method' => 'upi',
        ])->assertOk()->json('data.order');
        $this->assertSame($metro, $order['amount_paise']);

        // The admin sets the district by hand: it wins.
        $row = PriceLocation::where('user_id', $recruiter->id)->where('organisation_id', $org->id)->firstOrFail();
        $this->actingAsAdmin();
        $this->getJson("{$this->api}/admin/price-locations?status=all")->assertOk()->assertJsonPath('data.0.district', 'Hyderabad');
        $this->putJson("{$this->api}/admin/price-locations/{$row->id}", ['state' => 'Telangana', 'district' => 'Jagtial'])->assertOk();

        $this->forgetResolvedUser();
        \Laravel\Sanctum\Sanctum::actingAs($recruiter->fresh());
        $this->assertSame((int) round($monthly * 0.7 / 100) * 100,
            $this->getJson("{$this->api}/recruiter/job-plans?job_id={$jobId}")->json('data.plans.0.price_paise'));
    }

    public function test_company_state_and_district_are_picked_from_the_list(): void
    {
        $this->zones();
        $this->setPlan('recruiter_free_jobs', 0);
        $monthly = Plan::where('code', 'recruiter_monthly')->firstOrFail()->price_paise;

        $recruiter = $this->actingAsRecruiter();
        $org = Organisation::factory()->for($recruiter, 'recruiter')->verified()
            ->create(['city' => null, 'address' => 'Somewhere', 'pincode' => null]);
        $orgId = PublicId::encode('org', $org->id);

        // A district that is not in the state's list is refused.
        $this->patchJson("{$this->api}/recruiter/organisations/{$orgId}", ['state' => 'Telangana', 'city' => 'Banjara Hills'])
            ->assertUnprocessable()->assertJsonValidationErrors('city');
        $this->patchJson("{$this->api}/recruiter/organisations/{$orgId}", ['state' => 'Nowhere', 'city' => 'Jagtial'])
            ->assertUnprocessable()->assertJsonValidationErrors('state');

        // Picked from the list: priced by it, even with a misleading address.
        $this->patchJson("{$this->api}/recruiter/organisations/{$orgId}", [
            'state' => 'Telangana', 'city' => 'Jagtial', 'address' => 'Near Hyderabad highway',
        ])->assertOk()->assertJsonPath('data.state', 'Telangana')->assertJsonPath('data.city', 'Jagtial');

        $job = JobPosting::factory()->forRecruiter($recruiter)->create(['organisation_id' => $org->id, 'posting_status' => 'draft']);
        $data = $this->getJson("{$this->api}/recruiter/job-plans?job_id=".PublicId::encode('j', $job->id))->assertOk()->json('data');
        $this->assertSame((int) round($monthly * 0.7 / 100) * 100, $data['plans'][0]['price_paise']);
        $this->assertSame('Jagtial', $data['price_location']['district']);
        $this->assertSame('list', PriceLocation::where('organisation_id', $org->id)->value('source'));
    }

    public function test_a_paid_plan_needs_the_job_seekers_state_and_district(): void
    {
        $this->zones();
        $this->actingAsCandidate(['home_state' => null, 'home_city' => null, 'home_pincode' => null, 'address' => 'Somewhere']);
        $this->assertFalse($this->getJson("{$this->api}/subscription")->json('data.home_known'));

        $this->postJson("{$this->api}/payments/orders", ['audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'method' => 'upi'])
            ->assertUnprocessable()->assertJsonValidationErrors('home_city');

        $this->patchJson("{$this->api}/candidate/profile", ['home_state' => 'Telangana', 'home_city' => 'Jagtial'])->assertOk();
        $this->assertTrue($this->getJson("{$this->api}/subscription")->json('data.home_known'));
        $this->postJson("{$this->api}/payments/orders", ['audience' => 'jobSeeker', 'plan_id' => 'seeker_pro', 'method' => 'upi'])->assertOk();
    }

    public function test_a_map_or_gps_city_is_saved_as_its_listed_district(): void
    {
        $this->actingAsCandidate(['home_state' => null, 'home_city' => null, 'home_pincode' => null, 'address' => null]);

        // An older app sends the geocoder's city alone: the district and state are found.
        $this->patchJson("{$this->api}/candidate/profile", ['home_city' => 'Bangalore', 'home_pincode' => '560001'])->assertOk()
            ->assertJsonPath('data.home_state', 'Karnataka')->assertJsonPath('data.home_city', 'Bengaluru');

        // A locality, with the district in the picked address.
        $this->patchJson("{$this->api}/candidate/profile", [
            'home_city' => 'Banjara Hills', 'home_state' => null, 'home_pincode' => '500034',
            'address' => 'Road No. 12, Banjara Hills, Hyderabad, Telangana',
        ])->assertOk()->assertJsonPath('data.home_state', 'Telangana')->assertJsonPath('data.home_city', 'Hyderabad');

        // Picked from the lists: kept exactly; a district from another state is refused.
        $this->patchJson("{$this->api}/candidate/profile", ['home_state' => 'Telangana', 'home_city' => 'Jagtial'])->assertOk()
            ->assertJsonPath('data.home_city', 'Jagtial');
        $this->patchJson("{$this->api}/candidate/profile", ['home_state' => 'Telangana', 'home_city' => 'Pune'])
            ->assertUnprocessable()->assertJsonValidationErrors('home_city');
    }

    public function test_the_app_resolves_a_map_pick_to_its_listed_district(): void
    {
        $r = fn (array $q) => $this->getJson("{$this->api}/places/resolve?".http_build_query($q))->assertOk()->json('data');

        $this->assertSame(['state' => 'Telangana', 'district' => 'Hyderabad'],
            $r(['city' => 'Banjara Hills', 'district' => 'Hyderabad', 'state' => 'Telangana', 'pincode' => '500034']));
        $this->assertSame(['state' => 'Karnataka', 'district' => 'Bengaluru'], $r(['city' => 'Bangalore', 'state' => 'Karnataka']));
        $this->assertSame(['state' => 'Telangana', 'district' => 'Karimnagar'], $r(['city' => 'Gangadhara', 'district' => 'Karimnagar', 'state' => 'Telangana']));
        $this->assertSame(['state' => '', 'district' => ''], $r(['city' => 'Nowhere']));
    }

    public function test_a_village_or_taluk_town_gets_its_district_from_the_pincode(): void
    {
        $r = fn (array $q) => $this->getJson("{$this->api}/places/resolve?".http_build_query($q))->assertOk()->json('data');
        $tn = fn (string $d) => ['state' => 'Tamil Nadu', 'district' => $d];

        // A taluk town the geocoder names as its own district.
        $this->assertSame($tn('Coimbatore'), $r(['city' => 'Pollachi', 'district' => 'Pollachi', 'state' => 'Tamil Nadu', 'pincode' => '642001']));
        // A village with no district from the geocoder at all.
        $this->assertSame($tn('Madurai'), $r(['city' => 'Melur', 'state' => 'Tamil Nadu', 'pincode' => '625106']));
        // Old and other names.
        $this->assertSame($tn('Tiruchirappalli'), $r(['city' => 'Trichy', 'state' => 'Tamil Nadu']));
        $this->assertSame($tn('Thoothukudi'), $r(['city' => 'Tuticorin', 'state' => 'Tamil Nadu']));
        // A road named after another town does not decide it; the pincode does.
        $this->assertSame($tn('Namakkal'), $r(['city' => 'Rasipuram', 'state' => 'Tamil Nadu', 'pincode' => '637408', 'address' => 'Salem Main Road, Rasipuram']));
        // A newer district (split from Kanchipuram in 2019).
        $this->assertSame($tn('Chengalpattu'), $r(['city' => 'Tambaram', 'state' => 'Tamil Nadu', 'pincode' => '600045']));
        // A listed city stays itself.
        $this->assertSame($tn('Ooty'), $r(['city' => 'Ooty', 'district' => 'The Nilgiris', 'state' => 'Tamil Nadu', 'pincode' => '643001']));
        // A pincode split between districts (505467: Siddipet and Karimnagar):
        // the mandal / post office or the district in the address decides.
        $ts = fn (string $d) => ['state' => 'Telangana', 'district' => $d];
        $this->assertSame($ts('Karimnagar'), $r(['city' => 'Ogulapur', 'district' => 'Chigurumamidi', 'state' => 'Telangana', 'pincode' => '505467']));
        $this->assertSame($ts('Karimnagar'), $r(['city' => 'Ogulapoor', 'state' => 'Telangana', 'pincode' => '505467', 'address' => 'Ogulapoor, Chigurumamidi mandal, Karimnagar, Telangana']));
        $this->assertSame($ts('Siddipet'), $r(['city' => 'Husnabad', 'state' => 'Telangana', 'pincode' => '505467']));
        // The pincode alone is enough, state included.
        $this->assertSame($tn('Coimbatore'), $r(['pincode' => '642001']));

        // Saving the profile with an unlisted village city does the same.
        $this->actingAsCandidate(['home_state' => null, 'home_city' => null, 'home_pincode' => null, 'address' => null]);
        $this->patchJson("{$this->api}/candidate/profile", ['home_city' => 'Melur', 'home_pincode' => '625106'])->assertOk()
            ->assertJsonPath('data.home_state', 'Tamil Nadu')->assertJsonPath('data.home_city', 'Madurai');
    }

    public function test_a_pincode_across_a_state_border_is_no_mismatch(): void
    {
        $this->zones([['state' => 'Delhi', 'district' => '', 'zone' => (string) PriceZone::where('name', 'Small city')->value('id')]]);
        $pro = Plan::where('code', 'seeker_pro')->firstOrFail()->price_paise;

        // 110025 has post offices in Delhi and in Uttar Pradesh: it names
        // neither state alone, so a Delhi home with it is not a "mismatch".
        $this->assertNull(IndiaPlaces::stateOfPincode('110025'));
        $seeker = $this->actingAsCandidate(['home_state' => 'Delhi', 'home_city' => 'South East Delhi', 'home_pincode' => '110025']);
        $this->assertSame((int) round($pro * 0.7 / 100) * 100, $this->seekerPrice());
        $this->assertSame('ok', PriceLocation::where('user_id', $seeker->id)->value('status'));
    }

    public function test_a_district_filled_in_from_the_pincode_starts_no_90_day_hold(): void
    {
        $this->zones();
        $pro = Plan::where('code', 'seeker_pro')->firstOrFail()->price_paise;

        // Priced by the state alone before (an unlisted village), then the
        // backfill finds the district from the pincode.
        $seeker = $this->actingAsCandidate(['home_state' => 'Telangana', 'home_city' => 'Ogulapur', 'home_pincode' => '505467', 'address' => null]);
        PriceLocation::create(['user_id' => $seeker->id, 'audience' => 'jobSeeker', 'organisation_id' => 0,
            'state' => 'Telangana', 'district' => null, 'source' => 'list', 'status' => 'unclear']);
        (require database_path('migrations/2026_12_15_000001_fill_candidate_home_districts_by_pincode.php'))->up();

        $row = PriceLocation::where('user_id', $seeker->id)->first();
        $this->assertSame(['Telangana', 'Siddipet', null], [$row->state, $row->district, $row->previous_state]);
        $this->assertSame((int) round($pro * 0.7 / 100) * 100, $this->seekerPrice());
        $this->assertNull(PriceLocation::where('user_id', $seeker->id)->value('changed_at'));
    }

    public function test_admin_zone_rules_and_price_check(): void
    {
        $this->zones();
        $monthly = Plan::where('code', 'recruiter_monthly')->firstOrFail()->price_paise;

        $this->getJson("{$this->api}/admin/price-zones/check?state=Telangana&district=Hyderabad")
            ->assertOk()
            ->assertJsonPath('data.place.zone', 'Metro')
            ->assertJsonPath('data.plans.recruiter.0.price_label', \App\Services\PlanSettings::rupees((int) round($monthly * 1.2 / 100) * 100));

        $z = PriceZone::query()->get()->keyBy('name');
        // Two defaults, an unknown district, a % out of range: refused.
        $this->putJson("{$this->api}/admin/price-zones", ['zones' => [
            ['key' => (string) $z['Metro']->id, 'name' => 'Metro', 'percent' => 0, 'is_default' => true],
            ['key' => (string) $z['Normal']->id, 'name' => 'Normal', 'percent' => 0, 'is_default' => true],
        ], 'areas' => []])->assertStatus(422);
        $this->putJson("{$this->api}/admin/price-zones", ['zones' => [
            ['key' => 'x', 'name' => 'Normal', 'percent' => 0, 'is_default' => true],
        ], 'areas' => [['state' => 'Telangana', 'district' => 'Atlantis', 'zone' => 'x']]])->assertStatus(422);
        $this->putJson("{$this->api}/admin/price-zones", ['zones' => [
            ['key' => 'x', 'name' => 'Normal', 'percent' => -95, 'is_default' => true],
        ], 'areas' => []])->assertStatus(422);

        // Read-only admins see it but cannot change it.
        $this->actingAsAdmin('viewer');
        $this->getJson("{$this->api}/admin/price-zones")->assertOk();
        $this->putJson("{$this->api}/admin/price-zones", ['zones' => [], 'areas' => []])->assertForbidden();
    }
}
