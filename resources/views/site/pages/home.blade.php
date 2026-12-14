@extends('site.layout')

@section('title', 'Inthes — Nursing, lab & pharmacy jobs across India')
@section('description', 'Browse verified healthcare employers hiring nurses, lab technicians, pharmacists and allied staff. Apply free on the web or from the Inthes app.')

@push('page-scripts')
<script defer src="{{ asset('js/site/pages/jobs-home.js') }}?v={{ filemtime(public_path('js/site/pages/jobs-home.js')) }}"></script>
@endpush

@section('content')

{{-- ── hero ─────────────────────────────────────────────────────────────── --}}
<section class="hero-wash hero-wash-2 relative overflow-hidden border-b border-hairline-divider">
    {{-- Decorative layers, in order of depth. `data-parallax` moves them at
         different rates so the hero has a floor and the content sits above it;
         the rates are small because a marketing hero that slides is a hero
         nobody can read. --}}
    <div class="dot-grid absolute inset-0 opacity-60" aria-hidden="true" data-parallax="0.06"></div>
    <div class="orb float-slow absolute -right-[120px] -top-[100px] h-[420px] w-[420px]" aria-hidden="true" data-parallax="0.10"></div>
    <div class="orb float-slow absolute -bottom-[180px] left-[8%] h-[320px] w-[320px] opacity-70" aria-hidden="true" data-parallax="0.04"></div>

    <div class="relative mx-auto max-w-[1200px] px-page py-xxxl lg:px-xl lg:py-[84px]">
        <div class="grid grid-cols-1 items-center gap-xxl lg:grid-cols-[1.15fr,1fr]">

            {{-- `.enter` rather than a scroll reveal: this is already in view on
                 load, so an observer would fire immediately and the wait would
                 read as jank. --}}
            <div class="enter min-w-0">
                <span class="inline-flex items-center gap-sm rounded-chip border-chip border-primary-line bg-primary-light px-lg py-sm text-caption font-semibold text-primary-dark">
                    <span class="relative flex h-2 w-2">
                        <span class="absolute inset-0 animate-pulse-ring rounded-full bg-primary"></span>
                        <span class="relative h-2 w-2 rounded-full bg-primary"></span>
                    </span>
                    <span class="tabular-nums" data-count-to="{{ $stats['live_jobs'] }}">{{ number_format($stats['live_jobs']) }}</span>
                    live openings right now
                </span>

                <h1 class="mt-lg text-[36px] font-bold leading-[1.1] tracking-[-0.8px] text-ink sm:text-[52px]">
                    Healthcare jobs that
                    <span class="text-gradient">actually reply</span>
                </h1>

                <p class="mt-lg max-w-[520px] text-body text-ink-secondary">
                    Nursing, lab, pharmacy and allied roles from employers we verify before their
                    postings go live. Browse and apply right here, or from the Inthes app.
                </p>

                {{-- A real GET form to the browse page, so it works before any
                     JavaScript runs and its results are a shareable URL. --}}
                <form action="{{ route('site.jobs') }}" method="GET"
                      class="ring-gradient mt-xl flex flex-col gap-sm rounded-card p-md shadow-card sm:flex-row">
                    <div class="relative flex-1">
                        <span aria-hidden="true" class="pointer-events-none absolute left-md top-1/2 -translate-y-1/2 text-ink-muted">
                            @include('admin.partials.icon', ['name' => 'search', 'class' => 'h-[18px] w-[18px]'])
                        </span>
                        <input type="search" name="q" placeholder="Nurse, lab technician, pharmacist…"
                               class="h-[50px] w-full rounded-field bg-surface-muted pl-[42px] pr-md text-input text-ink placeholder:text-ink-muted
                                      border-hair border-transparent outline-none transition-[border-color,box-shadow] duration-micro
                                      focus:border-focus focus:border-primary focus:shadow-glow">
                    </div>
                    <div class="relative sm:w-[180px]">
                        <select name="city"
                                class="h-[50px] w-full cursor-pointer appearance-none rounded-field bg-surface-muted px-md pr-10 text-input text-ink
                                       border-hair border-hairline outline-none transition-[border-color,box-shadow] duration-micro
                                       focus:border-focus focus:border-primary focus:shadow-glow">
                            <option value="">Any city</option>
                            @foreach ($cities as $row)
                                <option value="{{ $row['city'] }}">{{ $row['city'] }}</option>
                            @endforeach
                        </select>
                        <span aria-hidden="true" class="pointer-events-none absolute right-md top-1/2 -translate-y-1/2 text-ink-muted">
                            @include('admin.partials.icon', ['name' => 'chevronDown', 'class' => 'h-5 w-5'])
                        </span>
                    </div>
                    <button type="submit"
                            class="sheen inline-flex h-[50px] items-center justify-center gap-sm rounded-button bg-primary px-xl text-btn font-semibold text-ink-onPrimary shadow-button
                                   transition-[background-color,transform] duration-micro ease-out hover:bg-primary-dark active:scale-[0.97]">
                        Search jobs
                    </button>
                </form>
                {{-- The template's "popular keywords" row. Real roles from the
                     live catalogue, not a hardcoded list — a shortcut that
                     offers a search returning nothing is worse than no
                     shortcut. Falls away entirely when nothing is posted. --}}
                @if ($categories)
                    <div class="mt-lg flex flex-wrap items-center gap-sm">
                        <span class="text-caption font-semibold text-ink-secondary">Popular:</span>
                        @foreach (collect($categories)->take(5) as $popular)
                            <a href="{{ route('site.jobs', ['role' => $popular['role']]) }}"
                               class="inline-flex min-h-[32px] items-center rounded-chip border-hair border-hairline bg-surface px-md py-[5px] text-caption text-ink-secondary
                                      transition-colors duration-micro hover:border-primary hover:bg-primary-light hover:text-primary-dark">
                                {{ $popular['role'] }}
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="mt-xl flex flex-wrap items-center gap-x-xxl gap-y-lg">
                    @foreach ([
                        ['value' => $stats['live_jobs'], 'label' => 'Live openings'],
                        ['value' => $stats['employers'], 'label' => 'Verified employers'],
                        ['value' => $stats['candidates'], 'label' => 'Registered candidates'],
                    ] as $stat)
                        <div>
                            {{-- The real figure is in the HTML; the counter animates
                                 up to it, so a reader without JS sees the number. --}}
                            <span class="block text-stat tabular-nums text-primary"
                                  data-count-to="{{ $stat['value'] }}">{{ number_format($stat['value']) }}</span>
                            <span class="block text-caption text-ink-muted">{{ $stat['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- The app, shown rather than described. Hidden below `lg`: on a
                 phone the visitor already has the device this is a picture
                 of, and the CTA below serves them better. --}}
            <div class="enter relative hidden lg:block" aria-hidden="true">
                <div class="relative mx-auto w-[300px]">
                    <div class="orb absolute -inset-8 opacity-80"></div>

                    {{-- A phone frame drawn in CSS, not an image asset: it stays
                         sharp at any density and costs no download. --}}
                    <div class="relative h-[600px] rounded-[38px] border-[10px] border-surface-dark bg-canvas shadow-raised">
                        <div class="absolute left-1/2 top-[10px] z-10 h-[5px] w-[80px] -translate-x-1/2 rounded-full bg-surface-dark/80"></div>

                        <div class="flex h-full flex-col overflow-hidden rounded-[28px]">
                            <div class="bg-primary px-lg pb-xl pt-xxl">
                                <span class="block text-kicker text-white/70">GOOD MORNING</span>
                                <span class="mt-xs block text-h3 text-white">Find your next role</span>
                                <div class="mt-md flex items-center gap-sm rounded-field bg-white/95 px-md py-sm">
                                    <span class="text-ink-muted">
                                        @include('admin.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])
                                    </span>
                                    <span class="text-bodysm text-ink-muted">Search jobs…</span>
                                </div>
                            </div>

                            <div class="flex-1 space-y-sm bg-canvas-alt p-md">
                                @forelse ($latest->take(3) as $preview)
                                    <div class="rounded-card border-hair border-hairline bg-surface p-md shadow-card">
                                        <div class="flex items-center gap-sm">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-logo bg-primary-light text-caption font-semibold text-primary-dark">
                                                {{ App\Support\Display::initials($preview->organisation) }}
                                            </span>
                                            <div class="min-w-0">
                                                <span class="block truncate text-caption font-semibold text-ink">{{ $preview->title }}</span>
                                                <span class="block truncate text-[11px] text-ink-muted">{{ $preview->city }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    {{-- No live job yet: placeholder rows, not invented
                                         listings, so the picture still reads as the app. --}}
                                    <span class="block text-caption font-semibold text-ink-secondary">Latest jobs</span>
                                    @foreach ([[70, 45], [80, 35], [60, 50], [75, 40]] as [$a, $b])
                                        <div class="rounded-card border-hair border-hairline bg-surface p-md shadow-card">
                                            <div class="flex items-center gap-sm">
                                                <span class="h-8 w-8 shrink-0 rounded-logo bg-primary-light"></span>
                                                <div class="min-w-0 flex-1 space-y-[6px]">
                                                    <span class="block h-[8px] rounded-full bg-hairline" style="width: {{ $a }}%"></span>
                                                    <span class="block h-[6px] rounded-full bg-surface-muted" style="width: {{ $b }}%"></span>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                @endforelse
                            </div>

                            {{-- The app's bottom tab bar. --}}
                            <div class="flex items-center justify-around border-t border-hairline bg-surface px-md py-sm">
                                @foreach (['home', 'search', 'briefcase', 'user'] as $i => $tab)
                                    <span class="{{ $i === 0 ? 'text-primary' : 'text-ink-muted' }}">
                                        @include('admin.partials.icon', ['name' => $tab, 'class' => 'h-5 w-5'])
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ── signed in: for you ──────────────────────────────────────────────────
     Only for a signed-in candidate (js/site/pages/jobs-home.js); a visitor
     never sees it, and the page they get stays fully server-rendered. --}}
<div x-data="homeForYou()" x-show="$store.auth.signedIn" x-cloak>
    {{-- An employer account: its own hiring (one account, one job). --}}
    <section class="mx-auto max-w-[1200px] px-page pt-xxl lg:px-xl" x-show="isEmployer">
        <div class="wa-card flex flex-col gap-lg lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <span class="block text-kicker text-ink-secondary" x-text="$store.auth.firstName ? 'HI ' + $store.auth.firstName.toUpperCase() : 'YOUR HIRING'"></span>
                <h2 class="mt-[2px] text-h2 text-ink">Your hiring</h2>
                <p class="mt-xs text-bodysm text-ink-secondary" x-text="postedTotal > 0 ? 'Your job posts and the people who applied, in the employer dashboard.' : 'Post your first job and applicants show up in your employer dashboard.'">Your job posts and the people who applied, in the employer dashboard.</p>
            </div>
            <div class="grid grid-cols-3 gap-sm text-center lg:w-[360px]">
                <a href="{{ url('/employer/jobs?status=active') }}" class="rounded-field bg-surface-muted px-sm py-md hover:bg-hairline">
                    <span class="block text-h2 tabular-nums text-ink" x-text="activeCount">0</span>
                    <span class="block text-caption text-ink-secondary">Live jobs</span>
                </a>
                <a href="{{ url('/employer/jobs?status=pending_approval') }}" class="rounded-field bg-surface-muted px-sm py-md hover:bg-hairline">
                    <span class="block text-h2 tabular-nums text-ink" x-text="pendingCount">0</span>
                    <span class="block text-caption text-ink-secondary">In review</span>
                </a>
                <a href="{{ url('/employer/jobs') }}" class="rounded-field bg-surface-muted px-sm py-md hover:bg-hairline">
                    <span class="block text-h2 tabular-nums text-ink" x-text="applicantsCount">0</span>
                    <span class="block text-caption text-ink-secondary">Applicants</span>
                </a>
            </div>
            <div class="flex gap-sm lg:w-[170px] lg:shrink-0 lg:flex-col">
                <a href="{{ url('/employer') }}" class="wa-btn-sm flex-1 lg:flex-none">Open dashboard</a>
                <a href="{{ url('/employer/jobs/new') }}" class="wa-btn-ghost-sm flex-1 lg:flex-none">Post a job</a>
            </div>
        </div>
    </section>

    {{-- A job seeker account: recommendations and applications. --}}
    <section class="mx-auto max-w-[1200px] px-page pt-xxl lg:px-xl" x-show="!isEmployer">
        <div class="grid gap-lg lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="min-w-0">
                <div class="mb-md flex items-end justify-between gap-md">
                    <div>
                        <span class="block text-kicker text-ink-secondary" x-text="$store.auth.firstName ? 'HI ' + $store.auth.firstName.toUpperCase() : 'FOR YOU'"></span>
                        <h2 class="mt-[2px] text-h2 text-ink">Recommended for you</h2>
                        <p class="mt-[2px] inline-flex items-center gap-xs text-caption font-medium text-primary">@include('admin.partials.icon', ['name' => 'sparkles', 'class' => 'h-[14px] w-[14px]']) AI-matched to your profile</p>
                    </div>
                    <a href="{{ route('site.jobs') }}" class="inline-flex min-h-[32px] items-center text-btnghost font-semibold text-primary-dark hover:underline">See all jobs</a>
                </div>
                <template x-if="busy">@include('site.ui.spinner')</template>
                <template x-if="!busy && !jobs.length">
                    @include('site.ui.empty', ['icon' => 'briefcase', 'title' => 'No matches yet', 'text' => 'Add your preferred roles and cities to your profile and we will pick jobs for you.'])
                </template>
                <div class="grid gap-sm sm:grid-cols-2" x-show="!busy && jobs.length">
                    <template x-for="job in jobs" :key="job.id">
                        @include('site.jobs.row')
                    </template>
                </div>
            </div>

            <aside class="wa-card self-start !p-lg">
                <div class="flex items-center justify-between">
                    <h2 class="text-h4 text-ink">Your applications</h2>
                    <a href="{{ url('/account/applications') }}" class="inline-flex min-h-[32px] items-center text-caption font-semibold text-primary-dark hover:underline">View all</a>
                </div>
                <div class="mt-md grid grid-cols-4 gap-xs text-center">
                    @foreach ([['applied', 'Applied'], ['shortlisted', 'Shortlisted'], ['selected', 'Selected'], ['rejected', 'Closed']] as [$status, $label])
                        <a href="{{ url('/account/applications?status='.$status) }}" class="rounded-field bg-surface-muted px-xs py-sm hover:bg-hairline">
                            <span class="block text-h3 tabular-nums text-ink" x-text="count('{{ $status }}')">0</span>
                            <span class="block text-[10.5px] font-medium text-ink-secondary">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
                <template x-if="!apps.length">
                    <p class="mt-md text-bodysm text-ink-secondary">No applications yet — apply to a job above in one click.</p>
                </template>
                <ul class="mt-md divide-y divide-hairline-divider" x-show="apps.length">
                    <template x-for="a in apps.slice(0, 3)" :key="a.id">
                        <li>
                            <a :href="'/account/applications/' + encodeURIComponent(a.id)" class="flex items-center gap-sm py-sm hover:text-primary-dark">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-bodysm font-semibold text-ink" x-text="a.job?.title"></span>
                                    <span class="block truncate text-caption text-ink-muted" x-text="a.job?.organisation"></span>
                                </span>
                                <span class="wa-pill shrink-0" :class="kit.appStatus(a.status).tone" x-text="kit.appStatus(a.status).label"></span>
                            </a>
                        </li>
                    </template>
                </ul>
            </aside>
        </div>
    </section>
</div>

{{-- ── trust strip ──────────────────────────────────────────────────────── --}}
<section class="border-b border-hairline-divider bg-canvas-alt">
    <div class="mx-auto max-w-[1200px] px-page py-lg lg:px-xl">
        <div class="grid grid-cols-2 gap-lg sm:grid-cols-4" data-reveal-group="60">
            @foreach ([
                ['icon' => 'badgeCheck', 'title' => 'Verified employers', 'body' => 'Document-checked before going live'],
                ['icon' => 'clipboard', 'title' => 'Smart Apply', 'body' => 'Only the fields that posting needs'],
                ['icon' => 'bell', 'title' => 'Real replies', 'body' => 'Notified when your status moves'],
                ['icon' => 'shieldCheck', 'title' => 'Free for candidates', 'body' => 'No fees, ever'],
            ] as $item)
                <div class="flex items-start gap-md" data-reveal>
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-field bg-primary-light text-primary">
                        @include('admin.partials.icon', ['name' => $item['icon'], 'class' => 'h-[18px] w-[18px]'])
                    </span>
                    <div class="min-w-0">
                        <span class="block text-bodysm font-semibold text-ink">{{ $item['title'] }}</span>
                        <span class="block text-caption text-ink-muted">{{ $item['body'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ── categories ───────────────────────────────────────────────────────── --}}
@if ($categories)
<section class="mx-auto max-w-[1200px] px-page py-xxl lg:px-xl">
    <div data-reveal>
        @include('site.partials.section-heading', [
            'kicker' => 'Browse by role',
            'title' => 'What are you trained for?',
            'hint' => 'Only roles with openings right now are listed.',
        ])
    </div>

    <div class="grid grid-cols-2 gap-md sm:grid-cols-3 lg:grid-cols-4" data-reveal-group="60">
        @foreach ($categories as $category)
            {{-- The template's category tile: centred, dashed edge, and the
                 whole card flooding brand red on hover rather than just its
                 border tinting. The dashed edge is what keeps a grid of these
                 from reading as a wall of boxes before you touch one. --}}
            <a href="{{ route('site.jobs', ['role' => $category['role']]) }}" data-reveal
               class="lift group block rounded-card border-hair border-dashed border-hairline-strong bg-surface p-lg text-center
                      transition-colors duration-micro hover:border-solid hover:border-primary hover:bg-primary hover:shadow-button">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-field bg-primary-light text-primary
                             transition-[transform,background-color,color] duration-micro
                             group-hover:scale-110 group-hover:bg-white/15 group-hover:text-ink-onPrimary">
                    @include('admin.partials.icon', ['name' => 'briefcase', 'class' => 'h-5 w-5'])
                </span>
                <h3 class="mt-md truncate text-h5 text-ink transition-colors duration-micro group-hover:text-ink-onPrimary">
                    {{ $category['role'] }}
                </h3>
                <p class="mt-[2px] text-caption text-ink-muted transition-colors duration-micro group-hover:text-white/80">
                    {{ $category['count'] }} {{ Str::plural('opening', $category['count']) }}
                </p>
            </a>
        @endforeach
    </div>
</section>
@endif

{{-- ── latest jobs ──────────────────────────────────────────────────────── --}}
@if ($latest->isNotEmpty())
<section class="mx-auto max-w-[1200px] px-page pb-xxl lg:px-xl">
    <div data-reveal>
        @include('site.partials.section-heading', [
            'kicker' => 'Fresh today',
            'title' => 'Latest openings',
            'action' => ['label' => 'See all jobs', 'href' => route('site.jobs')],
        ])
    </div>

    <div class="grid grid-cols-1 gap-md md:grid-cols-2 lg:grid-cols-3" data-reveal-group="70">
        @foreach ($latest as $job)
            <div data-reveal>
                @include('site.partials.job-card', ['job' => $job])
            </div>
        @endforeach
    </div>
</section>
@endif

{{-- ── how it works ─────────────────────────────────────────────────────── --}}
<section class="relative overflow-hidden border-y border-hairline-divider bg-canvas-alt">
    <div class="dot-grid absolute inset-0 opacity-40" aria-hidden="true"></div>

    <div class="relative mx-auto max-w-[1200px] px-page py-xxl lg:px-xl">
        <div data-reveal>
            @include('site.partials.section-heading', [
                'kicker' => 'How it works',
                'title' => 'Quick steps, no paperwork',
            ])
        </div>

        <div class="grid grid-cols-1 gap-md md:grid-cols-3" data-reveal-group="90">
            @foreach ([
                ['n' => '01', 'title' => 'Find the role', 'body' => 'Filter by city, shift and salary. Every employer here has passed a document check before their jobs went live.'],
                ['n' => '02', 'title' => 'Sign in once', 'body' => 'Sign in with your phone number — here or in the app. Your profile is built once and reused for every application.'],
                ['n' => '03', 'title' => 'Apply in seconds', 'body' => 'Smart Apply sends only what the employer asked for, and you can track every application in one place.'],
            ] as $i => $step)
                <div class="lift relative rounded-card border-hair border-hairline bg-surface p-lg shadow-card" data-reveal>
                    {{-- The connector between steps, on wide screens only —
                         stacked cards do not read as a left-to-right sequence. --}}
                    @if ($i < 2)
                        <span class="red-rule absolute right-[-12px] top-[38px] hidden h-[1px] w-[24px] opacity-50 md:block" aria-hidden="true"></span>
                    @endif
                    <span class="text-h2 text-primary/25">{{ $step['n'] }}</span>
                    <h3 class="mt-sm text-h4 text-ink">{{ $step['title'] }}</h3>
                    <p class="mt-xs text-bodysm text-ink-secondary">{{ $step['body'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ── full-bleed red band ──────────────────────────────────────────────────
     The template's signature call-to-action: a solid brand-colour band running
     edge to edge, breaking the page's run of white sections. It earns its
     loudness by sitting between browsing and the app pitch — the point where a
     visitor has seen the jobs and needs telling what to do next.
--}}
<section class="relative overflow-hidden bg-primary">
    {{-- Depth without an image: a soft light source top-right and the same dot
         grid the rest of the page uses, dropped to a white tint so it reads on
         red. Decorative, so hidden from assistive tech. --}}
    <div class="absolute inset-0 opacity-[0.18]" aria-hidden="true"
         style="background-image:radial-gradient(rgba(255,255,255,0.9) 1px,transparent 1px);background-size:22px 22px"></div>
    <div class="absolute -right-[140px] -top-[160px] h-[420px] w-[420px] rounded-full" aria-hidden="true"
         style="background-image:radial-gradient(circle,rgba(255,255,255,0.22) 0%,transparent 62%)"></div>

    <div class="relative mx-auto flex max-w-[1200px] flex-col items-center gap-lg px-page py-xxxl text-center lg:flex-row lg:justify-between lg:px-xl lg:text-left">
        <div class="min-w-0" data-reveal>
            <h2 class="text-[28px] font-bold leading-[1.15] tracking-[-0.5px] text-ink-onPrimary sm:text-[36px]">Ready to find your next role?</h2>
            <p class="mt-sm max-w-[560px] text-body text-white/85">
                Free for candidates, always. Browse every opening and apply right here — or
                from the app.
            </p>
        </div>

        <div class="flex shrink-0 flex-col gap-sm sm:flex-row" data-reveal="right">
            <a href="{{ route('site.jobs') }}"
               class="sheen inline-flex h-[52px] items-center justify-center rounded-button bg-white px-xxl text-btn font-semibold text-primary-dark
                      transition-transform duration-micro ease-out hover:bg-white/90 active:scale-[0.97]">
                Browse jobs
            </a>
            <a href="{{ route('site.get-app') }}"
               class="inline-flex h-[52px] items-center justify-center rounded-button border-btn border-white/60 px-xxl text-btn font-semibold text-ink-onPrimary
                      transition-colors duration-micro hover:bg-white/10">
                Get the app
            </a>
        </div>
    </div>
</section>

{{-- ── app + employer CTAs ──────────────────────────────────────────────── --}}
<section class="mx-auto max-w-[1200px] px-page py-xxl lg:px-xl">
    <div class="grid grid-cols-1 gap-md lg:grid-cols-[1.4fr,1fr]">

        <div class="red-wash relative overflow-hidden rounded-card border-hair border-primary-line p-xl" data-reveal="left">
            <div class="orb absolute -right-[60px] -top-[80px] h-[240px] w-[240px] opacity-70" aria-hidden="true"></div>

            <div class="relative flex flex-col items-start gap-lg sm:flex-row sm:items-center">
                <div class="min-w-0 flex-1">
                    <span class="block text-kicker text-primary-dark">FOR CANDIDATES</span>
                    <h2 class="mt-xs text-h2 text-ink">Apply here, or in the app</h2>
                    <p class="mt-sm max-w-[420px] text-bodysm text-ink-secondary">
                        Your profile, resume and every application you have sent, in one place —
                        on the web and in the app, with the same account.
                    </p>
                    <a href="{{ route('site.jobs') }}" class="mt-md inline-flex h-11 items-center justify-center rounded-button bg-primary px-xl text-btn font-semibold text-ink-onPrimary shadow-button transition-colors hover:bg-primary-dark">Browse &amp; apply</a>
                    <p class="mt-md text-caption text-ink-secondary">Prefer your phone? Get the app:
                    </p>
                    @include('site.partials.store-buttons')
                </div>

                @include('site.partials.qr-card', ['size' => 'w-[148px]', 'caption' => null])
            </div>
        </div>

        <div class="relative flex flex-col justify-between overflow-hidden rounded-card border-hair border-hairline bg-surface-dark p-xl" data-reveal="right">
            <div class="orb absolute -bottom-[100px] -left-[60px] h-[240px] w-[240px] opacity-40" aria-hidden="true"></div>

            <div class="relative">
                <span class="block text-kicker text-white/60">FOR EMPLOYERS</span>
                <h2 class="mt-xs text-h2 text-white">Hiring? Post in minutes</h2>
                <p class="mt-sm text-bodysm text-white/70">
                    Reach trained paramedical staff directly. Your first posting is free, and every
                    applicant arrives with a complete profile.
                </p>
            </div>
            <a href="{{ route('employer.post') }}" @click="Inthes.guardArea($event, 'recruiter')"
               class="sheen relative mt-lg inline-flex h-[50px] items-center justify-center rounded-button bg-white px-xl text-btn font-semibold text-ink
                      transition-transform duration-micro ease-out hover:bg-white/90 active:scale-[0.97]">
                Post a job
            </a>
        </div>
    </div>
</section>

@endsection
