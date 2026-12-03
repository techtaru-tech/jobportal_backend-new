{{--
  Sign-ins by platform: Android / iOS / Web, with a switch for both sides,
  employers or job seekers. Counted from `login_events` (one row per OTP
  sign-in), so it starts from the day that table was deployed.
  The daily chart is stacked HTML bars — no SVG namespace issues, no library.
--}}
<section x-data="{ side: 'all', hover: null,
                   P: [ { key: 'android', label: 'Android', color: '#22A35A' },
                        { key: 'ios', label: 'iOS', color: '#1F2937' },
                        { key: 'web', label: 'Web', color: '#2563EB' } ] }">
  @include('admin.partials.section-eyebrow', [
    'title' => 'Users by platform', 'hint' => 'Who signs in from the Android app, the iPhone app and the website',
  ])
  <template x-if="dash.data.logins">
    <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card p-lg">
      <div class="mb-lg flex flex-wrap items-start justify-between gap-md">
        <div>
          <h2 class="text-h3 text-ink">Sign-ins by platform</h2>
          <p class="mt-[2px] text-caption text-ink-muted">
            <span class="tabular-nums text-ink-secondary"
                  x-text="fmtNumber(P.reduce((t, p) => t + dash.data.logins[side].logins[p.key], 0))"></span>
            sign-ins in the selected range
          </p>
        </div>
        <div role="tablist" class="no-scrollbar inline-flex max-w-full gap-[2px] overflow-x-auto rounded-chip bg-surface-muted p-[3px]">
          <template x-for="tab in [{k:'all',l:'All'},{k:'recruiter',l:'Employers'},{k:'candidate',l:'Job seekers'}]" :key="tab.k">
            <button role="tab" :aria-selected="side === tab.k" @click="side = tab.k"
                    :class="side === tab.k ? 'bg-canvas font-semibold text-primary-dark shadow-card' : 'bg-transparent text-ink-secondary hover:text-ink'"
                    class="shrink-0 whitespace-nowrap rounded-chip px-lg py-[7px] text-chip transition-[background-color,color,box-shadow] duration-micro"
                    x-text="tab.l"></button>
          </template>
        </div>
      </div>

      {{-- One tile per platform. --}}
      <div class="grid grid-cols-1 gap-md sm:grid-cols-3">
        <template x-for="p in P" :key="p.key">
          <div class="rounded-card border-hair border-hairline p-md">
            <div class="flex items-center gap-sm">
              <span class="inline-block h-[10px] w-[10px] rounded-full" :style="`background:${p.color}`"></span>
              <span class="text-bodysm font-semibold text-ink" x-text="p.label"></span>
            </div>
            <span class="mt-xs block text-h2 font-semibold tabular-nums text-ink"
                  x-text="fmtNumber(dash.data.logins[side].users[p.key])"></span>
            <span class="block text-caption text-ink-muted">users signed in (all time)</span>
            <span class="mt-xs block text-caption text-ink-secondary"
                  x-text="fmtNumber(dash.data.logins[side].active[p.key]) + ' active · ' + fmtNumber(dash.data.logins[side].signups[p.key]) + ' new · ' + fmtNumber(dash.data.logins[side].logins[p.key]) + ' sign-ins in range'"></span>
            {{-- Share of all users across the three platforms. --}}
            <div class="mt-sm h-[6px] w-full overflow-hidden rounded-full bg-surface-muted">
              <div class="h-full rounded-full"
                   :style="(() => { const u = dash.data.logins[side].users; const t = u.android + u.ios + u.web; return `background:${p.color};width:${t ? Math.round(u[p.key] / t * 100) : 0}%` })()"></div>
            </div>
          </div>
        </template>
      </div>

      {{-- Daily sign-ins, stacked by platform. --}}
      <div class="mt-lg">
        <div class="mb-sm flex flex-wrap items-center gap-md text-caption text-ink-secondary">
          <span class="font-semibold text-ink">Daily sign-ins</span>
          <template x-for="p in P" :key="p.key">
            <span class="inline-flex items-center gap-xs">
              <span class="inline-block h-[8px] w-[8px] rounded-full" :style="`background:${p.color}`"></span>
              <span x-text="p.label"></span>
            </span>
          </template>
          <span class="ml-auto tabular-nums" x-show="hover !== null"
                x-text="hover === null ? '' : (() => { const d = dash.data.logins[side].series[hover]; return d.date + ' — Android ' + d.android + ' · iOS ' + d.ios + ' · Web ' + d.web })()"></span>
        </div>
        <div class="flex h-[180px] items-end gap-[2px] border-b border-hairline-divider">
          <template x-for="(d, i) in dash.data.logins[side].series" :key="d.date">
            <div class="flex h-full flex-1 flex-col-reverse" @mouseenter="hover = i" @mouseleave="hover = null"
                 :title="d.date">
              <template x-for="p in P" :key="p.key">
                <div :style="(() => { const max = Math.max(1, ...dash.data.logins[side].series.map(s => s.android + s.ios + s.web)); return `background:${p.color};height:${d[p.key] / max * 100}%;opacity:${hover === null || hover === i ? 1 : 0.45}` })()"></div>
              </template>
            </div>
          </template>
        </div>
        <div class="mt-xs flex justify-between text-[11px] tabular-nums text-ink-muted">
          <span x-text="dash.data.logins[side].series[0]?.date"></span>
          <span x-text="dash.data.logins[side].series.at(-1)?.date"></span>
        </div>
      </div>
    </div>
  </template>
</section>
