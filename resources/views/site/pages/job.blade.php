@extends('site.layout')

@php
    $salary = App\Support\Display::salary($job->salary_min, $job->salary_max);
    $summary = Str::limit(strip_tags((string) $job->about) ?: "{$job->title} at {$job->organisation} in {$job->city}.", 155);
@endphp

@section('title', "{$job->title} at {$job->organisation}, {$job->city} — Inthes")
@section('description', $summary)
@section('og_type', 'article')
@section('og_title', "{$job->title} — {$job->organisation}")
@section('og_description', $summary)
@section('canonical', route('site.job', $job->code))

@push('head')
@isset($shareUrl)
{{-- A shared /j/ link: the preview card points back at it, and the copy stays
     out of search (the /jobs/ page is the canonical one). --}}
<meta property="og:url" content="{{ $shareUrl }}">
<meta name="robots" content="noindex">
@endisset
{{--
  Google for Jobs structured data.

  The single highest-value thing on this page for a job board: it is what puts
  a posting into the jobs carousel rather than leaving it as one blue link.
  Every field here is required or strongly recommended by Google's spec, so
  they are emitted from real columns and omitted entirely when empty rather
  than filled with placeholders — a wrong `baseSalary` is worse than none.

  `validThrough` comes from `expires_at`, which only an admin sets. Absent
  means "no stated end date", which is a legitimate answer to the spec.
--}}
<script type="application/ld+json">
{!! json_encode(array_filter([
    '@context' => 'https://schema.org',
    '@type' => 'JobPosting',
    'title' => $job->title,
    'description' => $job->about ?: $job->title.' at '.$job->organisation,
    'identifier' => [
        '@type' => 'PropertyValue',
        'name' => 'Inthes',
        'value' => $job->code,
    ],
    'datePosted' => $job->posted_at->toIso8601String(),
    'validThrough' => $job->expires_at?->toIso8601String(),
    'employmentType' => $job->type ? strtoupper(str_replace(' ', '_', $job->type)) : null,
    'hiringOrganization' => [
        '@type' => 'Organization',
        'name' => $job->organisation,
    ],
    'jobLocation' => [
        '@type' => 'Place',
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'addressLocality' => $job->city,
            'postalCode' => $job->pincode ?: null,
            'addressCountry' => 'IN',
        ]),
    ],
    'baseSalary' => $job->salary_min ? [
        '@type' => 'MonetaryAmount',
        'currency' => 'INR',
        'value' => array_filter([
            '@type' => 'QuantitativeValue',
            'minValue' => $job->salary_min,
            'maxValue' => $job->salary_max,
            'unitText' => 'MONTH',
        ]),
    ] : null,
], fn ($v) => $v !== null && $v !== []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@push('page-scripts')
<script defer src="{{ asset('js/site/pages/jobs-detail.js') }}?v={{ filemtime(public_path('js/site/pages/jobs-detail.js')) }}"></script>
@endpush

@section('content')
@isset($appUrl)
{{-- Reached through a shared /j/ link: offer the app. Tapping tries the app's
     own scheme and falls back to the store if nothing answers. --}}
<div class="border-b border-hairline bg-primary-light">
  <div class="mx-auto flex max-w-[1200px] items-center gap-md px-page py-sm lg:px-xl">
    <p class="min-w-0 flex-1 text-bodysm font-medium text-primary-dark">Faster in the Inthes app — apply in one tap.</p>
    <a id="open-app" href="{{ $appUrl }}" data-store="{{ $storeUrl }}" class="wa-btn-sm shrink-0">Open in the app</a>
  </div>
</div>
<script>
document.getElementById('open-app').addEventListener('click', function (e) {
  if (this.getAttribute('href').indexOf('intent://') === 0) return // Android handles the fallback itself
  e.preventDefault()
  var store = this.dataset.store, left = false
  function gone() { left = true }
  document.addEventListener('visibilitychange', gone, { once: true })
  window.addEventListener('pagehide', gone, { once: true })
  window.location.href = this.getAttribute('href')
  setTimeout(function () { if (!left && !document.hidden) window.location.href = store }, 1200)
})
</script>
@endisset
<div class="mx-auto max-w-[1200px] px-page py-xl lg:px-xl">

    <nav aria-label="Breadcrumb" class="mb-lg flex flex-wrap items-center gap-xs text-caption text-ink-muted">
        <a href="{{ route('site.home') }}" class="inline-flex min-h-[32px] min-w-[32px] items-center justify-center transition-colors hover:text-ink">Home</a>
        @include('admin.partials.icon', ['name' => 'chevronRight', 'class' => 'h-3 w-3'])
        <a href="{{ route('site.jobs') }}" class="inline-flex min-h-[32px] min-w-[32px] items-center justify-center transition-colors hover:text-ink">Jobs</a>
        @include('admin.partials.icon', ['name' => 'chevronRight', 'class' => 'h-3 w-3'])
        <span class="truncate text-ink-secondary">{{ $job->title }}</span>
    </nav>

    {{-- Live layer (js/site/pages/jobs-detail.js): Apply / Save / match, from the API copy of this job. --}}
    <div x-data="jobPage(@js(['job' => $apiJob]))" class="grid grid-cols-1 gap-md lg:grid-cols-[1fr,340px]">

        {{-- ── the posting ──────────────────────────────────────────────── --}}
        <div class="space-y-md">
            <article class="rounded-card border-hair border-hairline bg-surface p-xl shadow-card">
                <div class="flex items-start gap-lg">
                    <span aria-hidden="true"
                          class="flex h-14 w-14 shrink-0 items-center justify-center rounded-logo bg-primary-light text-h3 font-semibold text-primary-dark">
                        {{ App\Support\Display::initials($job->organisation) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <h1 class="text-h1 text-ink">{{ $job->title }}</h1>
                        <p class="mt-xs flex flex-wrap items-center gap-xs text-body text-ink-secondary">
                            <span>{{ $job->organisation }}</span>
                            @if ($job->organisationRecord?->verified)
                                <span class="inline-flex items-center gap-xs rounded-field bg-primary-light px-md py-[4px] text-tag font-semibold text-primary-dark">
                                    @include('admin.partials.icon', ['name' => 'badgeCheck', 'class' => 'h-[13px] w-[13px]'])
                                    Verified
                                </span>
                            @endif
                        </p>
                        <p class="mt-xs text-caption text-ink-muted">
                            {{ $job->code }} · Posted {{ $job->posted_at->diffForHumans() }}
                        </p>
                    </div>
                </div>

                <dl class="mt-xl grid grid-cols-2 gap-lg sm:grid-cols-3 lg:grid-cols-5">
                    @foreach ([
                        ['label' => 'Location', 'value' => $job->pincode ? "{$job->city} — {$job->pincode}" : $job->city],
                        ['label' => 'Salary', 'value' => $salary],
                        ['label' => 'Experience', 'value' => $job->experience],
                        ['label' => 'Job type', 'value' => $job->type],
                        ['label' => 'Shift', 'value' => $job->shift],
                        // The rest only when the posting has them — as in the app's key-details grid.
                        ['label' => 'Openings', 'value' => $job->openings > 0 ? (string) $job->openings : null, 'optional' => true],
                        ['label' => 'Education', 'value' => $job->min_education, 'optional' => true],
                        ['label' => 'Gender', 'value' => $job->preferred_gender, 'optional' => true],
                        ['label' => 'Locality', 'value' => $job->locality, 'optional' => true],
                    ] as $fact)
                        @continue(!empty($fact['optional']) && blank($fact['value']))
                        <div class="min-w-0">
                            <dt class="text-kicker text-ink-secondary">{{ strtoupper($fact['label']) }}</dt>
                            <dd class="mt-[3px] break-words text-bodysm font-semibold text-ink">
                                {{ $fact['value'] ?: '—' }}
                            </dd>
                        </div>
                    @endforeach
                </dl>

                {{-- Only when there is one. `expires_at` is admin-set and
                     usually absent, and a "closes soon" line is worth a lot
                     when true and worth nothing invented. --}}
                @if ($job->expires_at)
                    <div class="mt-lg flex items-center gap-sm rounded-field bg-warning-bg px-md py-sm">
                        @include('admin.partials.icon', ['name' => 'alert', 'class' => 'h-4 w-4 shrink-0 text-warning'])
                        <p class="text-caption text-ink">
                            Applications close {{ $job->expires_at->format('j M Y') }}
                            ({{ $job->expires_at->diffForHumans() }}).
                        </p>
                    </div>
                @endif
            </article>

            {{-- Signed in: why this job fits (or does not). --}}
            @include('site.jobs.match')

            {{-- The app's fee warning (job_detail_view), under the key details. --}}
            @if ($job->charges_fee)
                <div class="flex items-start gap-md rounded-card border-hair border-warning/30 bg-warning-bg p-lg text-warning">
                    @include('admin.partials.icon', ['name' => 'alert', 'class' => 'mt-[1px] h-5 w-5 shrink-0'])
                    <p class="text-bodysm font-medium">This employer charges candidates a fee for this job.</p>
                </div>
            @endif

            {{-- The app's order and form: skills, about, responsibilities,
                 qualifications, benefits, then the employer. Skills,
                 qualifications and benefits are chips; responsibilities a list. --}}
            @foreach ([
                ['title' => 'Skills required', 'items' => $job->skills ?? [], 'as' => 'chips'],
                ['title' => 'About the job', 'items' => $job->about, 'as' => 'text'],
                ['title' => 'Responsibilities', 'items' => $job->duties ?? [], 'as' => 'list'],
                ['title' => 'Qualifications', 'items' => $job->qualifications ?? [], 'as' => 'chips'],
                ['title' => 'Benefits', 'items' => $job->benefits ?? [], 'as' => 'chips'],
            ] as $block)
                @continue(blank($block['items']))
                <section class="rounded-card border-hair border-hairline bg-surface p-xl shadow-card">
                    <h2 class="text-h3 text-ink">{{ $block['title'] }}</h2>
                    @if ($block['as'] === 'text')
                        <p class="mt-md whitespace-pre-line text-body text-ink-secondary">{{ $block['items'] }}</p>
                    @elseif ($block['as'] === 'chips')
                        <div class="mt-md flex flex-wrap gap-xs">
                            @foreach ($block['items'] as $item)
                                <span class="wa-tag !text-ink">{{ $item }}</span>
                            @endforeach
                        </div>
                    @else
                        <ul class="mt-md space-y-sm">
                            @foreach ($block['items'] as $item)
                                <li class="flex items-start gap-md text-bodysm text-ink-secondary">
                                    <span class="mt-[6px] h-[6px] w-[6px] shrink-0 rounded-full bg-primary"></span>
                                    <span>{{ $item }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach

            {{-- The employer, with everything the record actually holds. This
                 is the other half of the decision: a candidate is choosing a
                 workplace, not only a job title. --}}
            @php $org = $job->organisationRecord; @endphp
            <section class="rounded-card border-hair border-hairline bg-surface p-xl shadow-card" data-reveal>
                <h2 class="text-h3 text-ink">About {{ $job->organisation }}</h2>

                @if ($job->organisation_note)
                    <p class="mt-md whitespace-pre-line text-body text-ink-secondary">{{ $job->organisation_note }}</p>
                @endif

                @if ($org?->about)
                    <p class="mt-md whitespace-pre-line text-body text-ink-secondary">{{ $org->about }}</p>
                @endif

                @if ($org)
                    <dl class="mt-lg grid grid-cols-2 gap-lg sm:grid-cols-4">
                        @foreach ([
                            ['label' => 'Type', 'value' => $org->industry],
                            ['label' => 'Size', 'value' => $org->size?->value],
                            ['label' => 'Address', 'value' => $org->address],
                            ['label' => 'Verified since', 'value' => $org->verified_at?->format('M Y')],
                        ] as $fact)
                            @if ($fact['value'])
                                <div class="min-w-0">
                                    <dt class="text-kicker text-ink-secondary">{{ strtoupper($fact['label']) }}</dt>
                                    <dd class="mt-[3px] break-words text-bodysm font-semibold text-ink">{{ $fact['value'] }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>

                    @if ($org->website)
                        {{-- `noopener` and `nofollow`: an outbound link on a page
                             with user-supplied URLs should pass neither window
                             access nor ranking. --}}
                        <a href="{{ $org->website }}" target="_blank" rel="noopener nofollow"
                           class="group mt-lg inline-flex min-h-[32px] items-center gap-xs text-btnghost font-semibold text-primary-dark transition-colors hover:underline">
                            <span>Visit website</span>
                            <span class="nudge">
                                @include('admin.partials.icon', ['name' => 'chevronRight', 'class' => 'h-4 w-4'])
                            </span>
                        </a>
                    @endif
                @endif
            </section>

            {{--
              What Smart Apply will ask the candidate for.

              Shown because it is the honest answer to "can I apply for this?".
              Every job asks for the personal details in
              `ProfileField::alwaysRequired()` (name, gender, date of birth,
              address); the posting's own `required_fields` add to them. A
              stored value the enum no longer has (`skills`, `specialization`)
              is ignored, as the server's gate ignores it. Labels are Quick
              Apply's (js/site/quick-apply.js FIELD_LABEL).
            --}}
            @php
                $fieldLabels = [
                    'name' => 'Full name',
                    'gender' => 'Gender',
                    'dob' => 'Date of birth',
                    'address' => 'Address',
                    'qualification' => 'Highest qualification',
                    'experience' => 'Total experience',
                    'location' => 'Preferred cities',
                    'resume' => 'Resume',
                ];
                $requiredFields = collect(App\Enums\ProfileField::alwaysRequired())
                    ->map(fn ($f) => $f->value)
                    ->merge(collect($job->required_fields ?? [])->filter(fn ($f) => App\Enums\ProfileField::tryFrom((string) $f)))
                    ->unique()
                    ->values();
            @endphp
            <section class="rounded-card border-hair border-hairline bg-surface p-xl shadow-card" data-reveal>
                <h2 class="text-h3 text-ink">What you need to apply</h2>
                <p class="mt-xs text-bodysm text-ink-secondary">
                    Your profile needs these before you can apply. Quick Apply asks only for the ones you have not filled yet.
                </p>
                <div class="mt-md flex flex-wrap gap-xs">
                    @foreach ($requiredFields as $field)
                        <span class="inline-flex items-center gap-xs rounded-field bg-primary-light px-md py-[6px] text-tag font-semibold text-primary-dark">
                            @include('admin.partials.icon', ['name' => 'check', 'class' => 'h-[13px] w-[13px]'])
                            {{ $fieldLabels[$field] ?? Str::headline($field) }}
                        </span>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- ── apply rail ───────────────────────────────────────────────── --}}
        <aside class="space-y-md lg:sticky lg:top-[88px] lg:self-start">
            {{-- Apply, live: Quick Apply in a popup — sign in, fill only what
                 this job still needs, submit — without leaving the page. --}}
            <div class="rounded-card border-hair border-primary-line bg-primary-light p-xl">
                <span class="block text-kicker text-primary-dark">APPLY</span>
                <h2 class="mt-xs text-h3 text-ink">Apply for this job</h2>
                <p class="mt-sm text-bodysm text-ink-secondary">
                    One OTP to sign in, then only the details this job asks for — and you
                    can track the employer's reply right here.
                </p>
                <div class="mt-lg">
                    @include('site.jobs.apply-actions', ['full' => true])
                </div>
                <noscript>
                    <a href="{{ route('site.get-app') }}" class="mt-lg flex h-[50px] w-full items-center justify-center rounded-button bg-primary text-btn font-semibold text-ink-onPrimary">Apply in the app</a>
                </noscript>
            </div>

            <template x-if="kit.canCall(job) || kit.canWhatsapp(job)">
                <div class="rounded-card border-hair border-hairline bg-surface p-xl shadow-card">
                    <h2 class="text-h4 text-ink">Contact the employer</h2>
                    <div class="mt-md grid grid-cols-2 gap-sm">
                        <a x-show="kit.canCall(job)" :href="'tel:+91' + job.contact_phone" class="wa-btn-ghost-sm"><span x-html="ICONS.phone" class="[&>svg]:h-4 [&>svg]:w-4"></span>Call HR</a>
                        <a x-show="kit.canWhatsapp(job)" :href="kit.whatsappLink(job)" target="_blank" rel="noopener" class="wa-btn-ghost-sm !border-success !text-success hover:!bg-success-bg"><span x-html="ICONS.whatsapp" class="[&>svg]:h-4 [&>svg]:w-4"></span>WhatsApp</a>
                    </div>
                </div>
            </template>

            <div class="rounded-card border-hair border-hairline bg-surface p-xl shadow-card">
                <h2 class="text-h4 text-ink">Share this job</h2>
                <p class="mt-xs text-caption text-ink-muted">Anyone with the link can read the posting.</p>
                <div class="mt-md flex flex-wrap gap-sm">
                    <a href="https://wa.me/?text={{ urlencode($job->title.' at '.$job->organisation.' — '.route('site.job', $job->code)) }}"
                       target="_blank" rel="noopener"
                       class="inline-flex h-10 items-center justify-center rounded-button border-btn border-hairline bg-surface px-lg text-btnghost font-semibold text-ink
                              transition-colors hover:border-hairline-strong hover:bg-surface-muted">
                        WhatsApp
                    </a>
                    {{-- Reports in place and restores itself, and handles the
                         clipboard being refused — which it is on an insecure
                         origin, where the old version silently did nothing. --}}
                    <button type="button" @click="copyLink(@js(route('site.job', $job->code)), $event)"
                            class="inline-flex h-10 items-center justify-center rounded-button border-btn border-hairline bg-surface px-lg text-btnghost font-semibold text-ink
                                   transition-colors hover:border-hairline-strong hover:bg-surface-muted">
                        Copy link
                    </button>
                </div>
            </div>

            {{-- The app stays one scan away for anyone who would rather apply
                 from their phone — a side card, never a blocker. --}}
            <div class="hidden items-center gap-lg rounded-card border-hair border-hairline bg-surface p-xl shadow-card sm:flex">
                @include('site.partials.qr-card', ['size' => 'w-[92px]', 'caption' => null])
                <div>
                    <h2 class="text-h5 text-ink">Prefer the app?</h2>
                    <p class="mt-xs text-caption text-ink-secondary">
                        Scan with your phone camera to download Inthes — same account, same
                        applications, instant alerts.
                    </p>
                </div>
            </div>
        </aside>

        {{-- Phones: Apply stays in reach while the posting scrolls. --}}
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-hairline-divider bg-surface/95 px-page py-md backdrop-blur-md lg:hidden" style="padding-bottom: max(12px, env(safe-area-inset-bottom))">
            <template x-if="$store.auth.signedIn && job.own_posting">
                <a :href="'/employer/jobs/' + encodeURIComponent(job.id)" class="wa-btn w-full">View applicants</a>
            </template>
            <template x-if="$store.auth.signedIn && !job.own_posting && $store.jobs.hasApplied(job)">
                <a :href="$store.jobs.appFor(job) ? '/account/applications/' + encodeURIComponent($store.jobs.appFor(job).id) : '/account/applications'" class="wa-btn w-full !bg-success-bg !text-success !shadow-none">Applied ✓ · Track application</a>
            </template>
            <template x-if="!($store.auth.signedIn && (job.own_posting || $store.jobs.hasApplied(job)))">
                <div class="flex items-center gap-sm">
                    <button type="button" @click="$store.jobs.toggleSave(job)" :aria-label="$store.jobs.isSaved(job) ? 'Remove from saved jobs' : 'Save job'" :class="$store.jobs.isSaved(job) ? '!border-primary text-primary' : 'text-ink'" class="inline-flex h-[50px] w-[50px] shrink-0 items-center justify-center rounded-button border-btn border-hairline-strong bg-surface"><span x-html="ICONS.bookmark" :class="$store.jobs.isSaved(job) && '[&>svg]:fill-current'" class="[&>svg]:h-5 [&>svg]:w-5"></span></button>
                    <button type="button" @click="Inthes.quickApply(job)" class="wa-btn flex-1" x-text="kit.applyCta(job)">Apply now</button>
                </div>
            </template>
            <p class="mt-xs text-center text-caption text-ink-secondary" x-text="kit.readiness(job)"></p>
        </div>
    </div>
    <div class="h-[96px] lg:hidden" aria-hidden="true"></div>

    {{-- ── similar ──────────────────────────────────────────────────────── --}}
    @if ($similar->isNotEmpty())
        {{-- For job seekers — hidden from the employer viewing their own post. --}}
        <section class="mt-xxl" x-data x-show="!$store.ownPosting">
            @include('site.partials.section-heading', [
                'kicker' => 'You might also like',
                'title' => 'Similar openings',
                'action' => ['label' => 'See all jobs', 'href' => route('site.jobs')],
            ])
            <div class="stagger grid grid-cols-1 gap-md md:grid-cols-2 lg:grid-cols-4">
                @foreach ($similar as $other)
                    @include('site.partials.job-card', ['job' => $other])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
