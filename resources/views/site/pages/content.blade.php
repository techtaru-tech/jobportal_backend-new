@extends('site.layout')

@section('title', $title.' — Inthes')
@section('description', 'Inthes '.strtolower($title).'.')

@section('content')
<div class="mx-auto max-w-[820px] px-page py-xl lg:px-xl">
    <nav aria-label="Breadcrumb" class="mb-lg flex items-center gap-xs text-caption text-ink-muted">
        <a href="{{ route('site.home') }}" class="inline-flex min-h-[32px] min-w-[32px] items-center justify-center transition-colors hover:text-ink">Home</a>
        @include('admin.partials.icon', ['name' => 'chevronRight', 'class' => 'h-3 w-3'])
        <span class="text-ink-secondary">{{ $title }}</span>
    </nav>

    <span class="block text-kicker text-ink-secondary">{{ strtoupper($slug) }}</span>
    <h1 class="mt-[2px] text-h1 text-ink">{{ $title }}</h1>

    @if ($page?->updated_at)
        <p class="mt-sm text-caption text-ink-muted">Last updated {{ $page->updated_at->format('j M Y') }}</p>
    @endif

    <article class="mt-xl rounded-card border-hair border-hairline bg-surface p-xl shadow-card">
        @if (filled($page?->body))
            {{-- Plain text from the admin's textarea, with the app's two
                 conventions: "## " starts a heading and "- " a list item.
                 Every line is escaped — this copy never becomes markup. --}}
            @php
                $blocks = [];
                foreach (preg_split('/\R/', $page->body) as $line) {
                    $line = trim($line);
                    if ($line === '') { $blocks[] = ['gap']; continue; }
                    if (str_starts_with($line, '## ')) { $blocks[] = ['h', substr($line, 3)]; continue; }
                    if (str_starts_with($line, '- ')) {
                        $last = array_key_last($blocks);
                        if ($last !== null && $blocks[$last][0] === 'ul') { $blocks[$last][1][] = substr($line, 2); }
                        else { $blocks[] = ['ul', [substr($line, 2)]]; }
                        continue;
                    }
                    $blocks[] = ['p', $line];
                }
            @endphp
            <div class="space-y-sm text-body text-ink-secondary">
                @foreach ($blocks as $b)
                    @if ($b[0] === 'h')
                        <h2 class="pt-md text-h4 text-ink">{{ $b[1] }}</h2>
                    @elseif ($b[0] === 'ul')
                        <ul class="list-disc space-y-xs pl-lg">
                            @foreach ($b[1] as $item)<li>{{ $item }}</li>@endforeach
                        </ul>
                    @elseif ($b[0] === 'p')
                        <p>{{ $b[1] }}</p>
                    @endif
                @endforeach
            </div>
        @else
            <div class="flex flex-col items-center justify-center py-xxl text-center">
                <div class="red-wash flex h-[76px] w-[76px] items-center justify-center rounded-card border-hair border-hairline text-ink-muted">
                    @include('admin.partials.icon', ['name' => 'fileText', 'class' => 'h-[28px] w-[28px]'])
                </div>
                <h2 class="mt-lg text-h4 text-ink">Nothing here yet</h2>
                <p class="mt-xs max-w-sm text-bodysm text-ink-secondary">
                    This page has not been written yet. It is edited from the admin panel, so it
                    will appear here as soon as it is.
                </p>
            </div>
        @endif
    </article>

    {{-- Who to reach — on the Contact page and on every policy page. --}}
    @php
        $c = $contact ?? [];
        $rows = array_filter([
            'Business name' => $c['business_name'] ?? null,
            'Email' => $c['email'] ?? null,
            'Phone' => $c['phone_display'] ?? ($c['phone'] ?? null),
            'Support hours' => $c['hours'] ?? null,
            'Address' => $c['address'] ?? null,
        ], fn ($v) => filled($v));
    @endphp
    @if ($rows && in_array($slug, ['contact', 'terms', 'privacy', 'refund', 'cancellation'], true))
        <section class="mt-md rounded-card border-hair border-hairline bg-surface p-xl shadow-card">
            <h2 class="text-h4 text-ink">{{ $slug === 'contact' ? 'How to reach us' : 'Contact us' }}</h2>
            <dl class="mt-md grid gap-md sm:grid-cols-[160px_1fr]">
                @foreach ($rows as $label => $value)
                    <dt class="text-bodysm font-semibold text-ink">{{ $label }}</dt>
                    <dd class="text-bodysm text-ink-secondary">
                        @if ($label === 'Email')<a href="mailto:{{ $value }}" class="text-primary-dark hover:underline">{{ $value }}</a>
                        @elseif ($label === 'Phone')<a href="tel:{{ $c['phone'] ?? $value }}" class="text-primary-dark hover:underline">{{ $value }}</a>
                        @else{{ $value }}@endif
                    </dd>
                @endforeach
            </dl>
        </section>
    @endif

    @if ($slug === 'contact')
        <div class="mt-md rounded-card border-hair border-primary-line bg-primary-light p-xl">
            <h2 class="text-h4 text-ink">Hiring, or need help with an application?</h2>
            <p class="mt-xs text-bodysm text-ink-secondary">
                Employers can post and manage jobs, and candidates can apply and track
                applications — on the web or in the app, with the same account.
            </p>
            <div class="mt-lg flex flex-wrap gap-sm">
                <a href="{{ route('employer.post') }}" @click="Inthes.guardArea($event, 'recruiter')"
                   class="inline-flex h-[46px] items-center justify-center rounded-button bg-primary px-lg text-btn font-semibold text-ink-onPrimary shadow-button
                          transition-[background-color,transform] duration-micro hover:bg-primary-dark active:scale-[0.97]">
                    Post a job
                </a>
                <a href="{{ route('site.get-app') }}"
                   class="inline-flex h-[46px] items-center justify-center rounded-button border-btn border-primary bg-surface px-lg text-btn font-semibold text-primary
                          transition-colors hover:bg-primary-light">
                    Get the app
                </a>
            </div>
        </div>
    @endif
</div>
@endsection
