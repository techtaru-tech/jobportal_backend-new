<?php

namespace App\Http\Controllers\Api;

use App\Enums\LanguageLevel;
use App\Enums\OrganisationIndustry;
use App\Http\Resources\CandidateProfileResource;
use App\Models\CandidateProfile;
use App\Services\OptionListService;
use App\Services\ResumeRenderer;
use App\Services\ResumeWriter;
use App\Services\ResumeWriterUnavailable;
use App\Support\ApiResponse;
use App\Support\Display;
use App\Support\FileRetention;
use App\Support\PrivateFiles;
use App\Support\ResumePdf;
use App\Support\VideoProbe;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** §3 Candidate profile. */
class CandidateProfileController extends ApiController
{
    /** GET /candidate/profile (§3.1) */
    public function show(Request $request): JsonResponse
    {
        return $this->respond($this->profile($request));
    }

    /**
     * PATCH /candidate/profile (§3.2 + §3.3)
     *
     * One partial-update endpoint covers the personal-info screen, the home
     * location, and the Smart Apply fields; only the keys present in the body
     * are touched. Phone is deliberately not updatable here (§3.2).
     */
    public function update(Request $request): JsonResponse
    {
        $profile = $this->profile($request);

        $validated = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'gender' => ['sometimes', 'nullable', Rule::in(['Male', 'Female', 'Other'])],
            'dob' => ['sometimes', 'nullable', 'date', 'before:today'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'marital_status' => ['sometimes', 'nullable', Rule::in(config('options.marital_statuses'))],
            'father_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'mother_name' => ['sometimes', 'nullable', 'string', 'max:120'],

            // Where the candidate lives — distinct from `location` (§3.3, §3.9),
            // which is where they want to work.
            'home_pincode' => ['sometimes', 'nullable', 'string', 'max:10'],
            'home_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'home_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'home_state' => ['sometimes', 'nullable', Rule::in(config('options.states'))],
            // Picked from the state's own list once a state is picked in the
            // same request. Only then: builds from before the state picker
            // send a GPS-derived city on its own, and that must keep saving.
            'home_city' => [
                'sometimes',
                'nullable',
                'string',
                'max:80',
                function (string $attribute, mixed $value, Closure $fail) use ($request) {
                    $state = $request->input('home_state');
                    if (blank($value) || blank($state)) {
                        return;
                    }
                    $cities = config("options.state_cities.{$state}", []);
                    if ($cities !== [] && ! in_array($value, $cities, true)) {
                        $fail("Pick a city in {$state}.");
                    }
                },
            ],
            'native_place' => ['sometimes', 'nullable', 'string', 'max:120'],
            // Freeform, not Rule::in — a candidate who is not Indian is not a
            // case this app can afford to reject at the door.
            'nationality' => ['sometimes', 'nullable', 'string', 'max:80'],
            // Exactly ten digits — an Indian mobile number, the same shape the
            // app's own field enforces. Blank is still allowed: both are optional.
            'alternate_phone' => ['sometimes', 'nullable', 'digits:10'],
            'whatsapp_number' => ['sometimes', 'nullable', 'digits:10'],

            'qualification' => ['sometimes', 'nullable', 'string', 'max:120'],
            'experience' => ['sometimes', 'nullable', 'string', 'max:40'],
            'managed_team' => ['sometimes', 'nullable', 'boolean'],
            'location' => ['sometimes', 'nullable', 'array'],
            'location.*' => ['string', 'max:80'],
        ]);

        foreach (['location'] as $list) {
            if (array_key_exists($list, $validated)) {
                $validated[$list] = Display::cleanList($validated[$list]);
            }
        }

        $validated = $this->placeHome($validated, $profile);

        $profile->fill($validated)->save();

        return $this->respond($profile, 'Profile updated.');
    }

    /** PATCH /candidate/profile/preferences (§3.9) */
    public function updatePreferences(Request $request): JsonResponse
    {
        $profile = $this->profile($request);

        $validated = $request->validate([
            'preferred_roles' => ['sometimes', 'nullable', 'array'],
            'preferred_roles.*' => ['string', 'max:80'],
            // Validated against the resolved lists, not `config()` directly:
            // these two are admin-editable, and reading the config file here
            // would reject a job type the picker had just offered.
            'preferred_job_types' => ['sometimes', 'nullable', 'array'],
            'preferred_job_types.*' => [Rule::in(app(OptionListService::class)->list('job_types'))],
            'preferred_shifts' => ['sometimes', 'nullable', 'array'],
            'preferred_shifts.*' => [Rule::in(app(OptionListService::class)->list('shifts'))],
            // The same enum an employer's own organisation industry is
            // validated against — a candidate's stated preference and a
            // job's actual `organisation_industry` have to speak the same
            // words to ever be matched against each other.
            'preferred_organisation_types' => ['sometimes', 'nullable', 'array'],
            // The same open list employers pick their industry from.
            'preferred_organisation_types.*' => ['string', 'max:40'],
            'expected_salary' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        foreach (['preferred_roles', 'preferred_job_types', 'preferred_shifts', 'preferred_organisation_types'] as $list) {
            if (array_key_exists($list, $validated)) {
                $validated[$list] = Display::cleanList($validated[$list]);
            }
        }

        $profile->fill($validated)->save();

        return $this->respond($profile, 'Preferences updated.');
    }

    /** PUT /candidate/profile/languages (§3.8) — full replace. */
    public function updateLanguages(Request $request): JsonResponse
    {
        $profile = $this->profile($request);

        $validated = $request->validate([
            'languages' => ['present', 'array'],
            'languages.*' => ['string', 'max:40'],
            'language_levels' => ['sometimes', 'array'],
            // Validated through the enum, which also accepts the proficiency
            // scale this replaced — an app already on somebody's phone keeps
            // working after this deploys instead of failing every save. See
            // `LanguageLevel::coerce`.
            'language_levels.*' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (LanguageLevel::coerce($value) === null) {
                        $fail('That is not one of the language abilities on offer.');
                    }
                },
            ],
            // Native / Professional / Conversational — optional, and
            // `sometimes` so a build that only knows about abilities keeps
            // saving. A key it does not send leaves what is on record alone.
            'language_proficiencies' => ['sometimes', 'array'],
            'language_proficiencies.*' => ['nullable', Rule::in(config('options.language_proficiencies'))],
        ]);

        $languages = Display::cleanList($validated['languages']);

        if (array_key_exists('language_proficiencies', $validated)) {
            $profile->language_proficiencies = collect($validated['language_proficiencies'])
                ->only($languages)
                ->filter(fn ($value) => filled($value))
                ->all();
        } else {
            // Unsent, but a language that was just removed must not leave its
            // proficiency behind.
            $profile->language_proficiencies = collect($profile->language_proficiencies ?? [])
                ->only($languages)
                ->all();
        }

        $profile->fill([
            'languages' => $languages,
            // Stored as the enum's own value, so an old level sent by an old
            // build lands on the record in the new vocabulary rather than
            // being kept as something no picker can show.
            'language_levels' => collect($validated['language_levels'] ?? [])
                ->only($languages)
                ->map(fn ($level) => LanguageLevel::coerce($level)?->value)
                ->filter(fn ($level) => filled($level))
                ->all(),
        ])->save();

        return $this->respond($profile, 'Languages updated.');
    }

    /** PATCH /candidate/profile/about (§3.10) */
    public function updateAbout(Request $request): JsonResponse
    {
        $profile = $this->profile($request);

        $validated = $request->validate([
            'about' => ['present', 'nullable', 'string', 'max:2000'],
            // The client's own filler-question example — optional, and a
            // capped *select* rather than a typed line: 2–3 genuine
            // interests read better on a resume than a paragraph of them.
            //
            // `sometimes`, not `present` like `about` above: an app build
            // from before this field existed sends this endpoint with only
            // `about` in the body, and that save must keep working rather
            // than 422 on a key it has never heard of. The same is true of
            // the build that sent it as free text on launch day — that key
            // is simply absent from a request this validation still accepts.
            'hobbies' => ['sometimes', 'nullable', 'array', 'max:3'],
            // The config lists are suggestions: a candidate can add their own
            // from the picker, so any short value is accepted.
            'hobbies.*' => ['string', 'max:60'],
            'skills' => ['sometimes', 'nullable', 'array'],
            'skills.*' => ['string', 'max:60'],
        ]);

        // Typed values arrive with stray spaces and repeats; the list shown
        // on the resume should not.
        foreach (['hobbies', 'skills'] as $list) {
            if (array_key_exists($list, $validated) && is_array($validated[$list])) {
                // "Chess" and "chess" are one hobby, whichever was typed.
                $validated[$list] = $this->dedupeCaseInsensitive($validated[$list]);
            }
        }

        $profile->fill($validated)->save();

        return $this->respond($profile, 'About updated.');
    }

    /** PATCH /candidate/profile/availability */
    public function updateAvailability(Request $request): JsonResponse
    {
        $profile = $this->profile($request);

        $validated = $request->validate([
            'currently_employed' => ['sometimes', 'nullable', 'boolean'],
            // A shortlist offered by the app, not a closed enum — an
            // employer's unusual contractual notice must never be rejected
            // outright. See `config('options.notice_periods')`.
            'notice_period' => ['sometimes', 'nullable', 'string', 'max:40'],
            'last_working_date' => ['sometimes', 'nullable', 'date'],
            'immediate_joiner' => ['sometimes', 'nullable', 'boolean'],
            'earliest_joining_date' => ['sometimes', 'nullable', 'date'],
            'willing_to_relocate' => ['sometimes', 'nullable', 'boolean'],
            'has_vehicle' => ['sometimes', 'nullable', 'boolean'],
            'has_driving_licence' => ['sometimes', 'nullable', 'boolean'],
        ]);

        $profile->fill($validated)->save();

        return $this->respond($profile, 'Availability updated.');
    }

    /**
     * POST /candidate/profile/resume/generate (§3.11)
     *
     * Renders a plain resume from the profile. The only way a resume comes
     * to exist: the upload endpoint is gone, so a candidate's document is
     * always a rendering of the profile the recruiter is reading anyway.
     */
    public function generateResume(Request $request, ResumeRenderer $renderer): JsonResponse
    {
        [$fileName, $url] = $renderer->generate($this->profile($request));

        return ApiResponse::data([
            'resume' => $fileName,
            'resume_url' => $url,
        ], 'Resume created from your profile.');
    }

    /**
     * POST /candidate/profile/ai/about — AI Resume Builder.
     *
     * Drafts the About summary from the profile (improving `about` when one
     * is sent). Returns the draft only; the candidate saves it, edited or
     * not, with PATCH /candidate/profile/about.
     */
    public function writeAbout(Request $request, ResumeWriter $writer): JsonResponse
    {
        $validated = $request->validate([
            'about' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->drafted(fn () => ['about' => $writer->about($this->profile($request), $validated['about'] ?? null)]);
    }

    /**
     * POST /candidate/profile/ai/experience — AI Resume Builder.
     *
     * Drafts one job's description from the fields in the form, so it works
     * before the entry is saved. Returns the draft only.
     */
    public function writeExperience(Request $request, ResumeWriter $writer): JsonResponse
    {
        $validated = $request->validate([
            'designation' => ['required', 'string', 'max:120'],
            'organization' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:120'],
            'start_date' => ['nullable', 'string', 'max:20'],
            'end_date' => ['nullable', 'string', 'max:20'],
            'currently_working' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'designation.required' => 'Add your designation first.',
            'organization.required' => 'Add the organisation name first.',
        ]);

        $end = ($validated['currently_working'] ?? false) ? 'Present' : ($validated['end_date'] ?? null);
        $validated['period'] = collect([$validated['start_date'] ?? null, $end])->filter()->implode(' – ');

        return $this->drafted(fn () => ['description' => $writer->experience($this->profile($request), $validated)]);
    }

    /** 503 with the writer's own message when Gemini is not set up or busy. */
    private function drafted(Closure $draft): JsonResponse
    {
        try {
            return ApiResponse::data($draft(), 'Written by AI — check it and edit anything that is not right.');
        } catch (ResumeWriterUnavailable $e) {
            return ApiResponse::error($e->getMessage(), 503);
        }
    }

    /** POST /candidate/profile/photo (§3.12) */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $limits = config('options.uploads.photo');

        $request->validate([
            'file' => ['required', 'image', 'mimes:'.implode(',', $limits['mimes']), 'max:'.$limits['max_kb']],
        ], [
            'file.mimes' => 'Upload a JPG or PNG image.',
            'file.max' => 'Your photo must be smaller than 3 MB.',
        ]);

        $profile = $this->profile($request);
        $previousPath = $profile->photo_path;

        $path = $request->file('file')->store("photos/{$profile->user_id}", 'public');

        $profile->fill(['photo_path' => $path])->save();

        FileRetention::replacePublic($previousPath);

        return ApiResponse::data([
            'photo_url' => PrivateFiles::publicUrl($path),
        ], 'Photo updated.');
    }

    /**
     * DELETE /candidate/profile/photo (§3.12)
     *
     * Replacing a photo was always possible; clearing one was not, so a
     * candidate who uploaded the wrong image could only ever cover it with
     * another. Mirrors the intro-video delete.
     */
    public function deletePhoto(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $previousPath = $profile->photo_path;

        $profile->fill(['photo_path' => null])->save();

        FileRetention::replacePublic($previousPath);

        return ApiResponse::message('Photo removed.');
    }

    /**
     * POST /candidate/profile/intro-video (§3.13)
     *
     * The app enforces the ≤60s cap on both camera capture and gallery pick,
     * but some OEM camera apps ignore the requested cap, so duration is
     * re-checked here regardless of what the client already validated.
     */
    public function uploadIntroVideo(Request $request): JsonResponse
    {
        $limits = config('options.uploads.intro_video');

        $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', $limits['mimes']), 'max:'.$limits['max_kb']],
        ], [
            'file.mimes' => 'Upload your intro video as an MP4 or MOV file.',
            'file.max' => 'Your intro video must be smaller than 50 MB.',
        ]);

        $file = $request->file('file');
        $seconds = VideoProbe::durationSeconds($file->getRealPath());

        if ($seconds !== null && $seconds > $limits['max_seconds']) {
            throw ValidationException::withMessages([
                'file' => ['Your intro video must be 60 seconds or shorter.'],
            ])->status(422);
        }

        $profile = $this->profile($request);
        $previousPath = $profile->intro_video_path;
        $previousThumbnail = $profile->intro_video_thumbnail_path;

        $path = $file->store("intro-videos/{$profile->user_id}", PrivateFiles::DISK);

        $profile->fill([
            'intro_video_path' => $path,
            // No thumbnail extraction dependency (ffmpeg) is assumed present —
            // see API_NOTES.md. The poster frame is left null until one is
            // wired up rather than shipping a broken image URL.
            'intro_video_thumbnail_path' => null,
            'intro_video_seconds' => $seconds !== null ? (int) round($seconds) : null,
        ])->save();

        FileRetention::replacePrivate($previousPath);
        FileRetention::replacePublic($previousThumbnail);

        return ApiResponse::data([
            'intro_video_url' => PrivateFiles::url($path),
        ], 'Intro video uploaded.');
    }

    /** DELETE /candidate/profile/intro-video (§3.13) */
    public function deleteIntroVideo(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $previousPath = $profile->intro_video_path;
        $previousThumbnail = $profile->intro_video_thumbnail_path;

        $profile->fill([
            'intro_video_path' => null,
            'intro_video_thumbnail_path' => null,
            'intro_video_seconds' => null,
        ])->save();

        FileRetention::replacePrivate($previousPath);
        FileRetention::replacePublic($previousThumbnail);

        return ApiResponse::message('Intro video removed.');
    }

    private function profile(Request $request): CandidateProfile
    {
        return $request->user()->profile();
    }

    private function dedupeCaseInsensitive(array $values): array
    {
        $seen = [];
        $result = [];

        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);
            $key = mb_strtolower($value);

            if ($value !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $value;
            }
        }

        return $result;
    }

    private function respond(CandidateProfile $profile, ?string $message = null): JsonResponse
    {
        $profile->load(['educations', 'workExperiences', 'user']);

        return ApiResponse::data(new CandidateProfileResource($profile), $message);
    }

    /**
     * A city from the map or GPS (a locality like "Banjara Hills", or a
     * spelling the list does not use) becomes the listed district it is in,
     * and fills the state when none was sent — so district prices never
     * depend on how a geocoder spelled a place.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function placeHome(array $validated, \App\Models\CandidateProfile $profile): array
    {
        if (! array_key_exists('home_city', $validated) || blank($validated['home_city'])) {
            return $validated;
        }
        $state = $validated['home_state'] ?? (array_key_exists('home_state', $validated) ? null : $profile->home_state);
        $state = \App\Support\IndiaPlaces::state($state);
        $pinState = \App\Support\IndiaPlaces::stateOfPincode($validated['home_pincode'] ?? $profile->home_pincode);
        $city = (string) $validated['home_city'];

        if ($state !== null && in_array($city, config("options.state_cities.{$state}", []), true)) {
            return $validated;
        }

        $hit = \App\Support\IndiaPlaces::district($city, $state ?? $pinState)
            ?? (filled($validated['address'] ?? null) ? \App\Support\IndiaPlaces::district($validated['address'], $state ?? $pinState) : null)
            ?? ($state === null && $pinState === null ? \App\Support\IndiaPlaces::district($city) : null);
        if ($hit !== null) {
            [$validated['home_state'], $validated['home_city']] = $hit;
        }

        return $validated;
    }
}
