{{--
  District prices — plan prices by district (App\Services\PlanPricing).
  A few zones, each a % on every plan; every state is in a zone and any
  district can be put in another. Below: check a price, and the Location
  check list of buyers whose district was unclear, mismatched or changed.
--}}
<template x-if="view === 'priceZones'">
  <div class="animate-enter-up" x-init="loadZones()">
    @include('admin.partials.page-header', [
      'kicker' => 'Plans & pricing',
      'title' => 'District prices',
      'description' => 'Make plans cost more or less by district. Put each state in a zone, change single districts if needed. The employer’s company address or the job seeker’s home address decides the price.',
    ])

    <template x-if="zones.busy && !zones.draft">
      @include('admin.partials.loading-panel', ['label' => 'Loading district prices…'])
    </template>

    <template x-if="zones.draft">
      <div class="space-y-xl">

        {{-- 1. Zones --}}
        <section class="rounded-card bg-surface border-hair border-hairline shadow-card">
          <div class="flex items-start justify-between gap-md border-b border-hairline-divider px-lg py-md">
            <div class="min-w-0">
              <span class="block text-kicker text-ink-secondary">1 · PRICE ZONES</span>
              <span class="block text-caption text-ink-muted">Each zone changes every plan’s price by a %. + makes it dearer, − cheaper, 0 keeps the plan price. The default zone is for every state and district not placed in another.</span>
            </div>
            <button type="button" x-show="can('billing.plans')" @click="addZone()" class="wa-btn-sm shrink-0">
              <span x-html="ICONS.plus" class="[&>svg]:h-4 [&>svg]:w-4"></span> Add zone
            </button>
          </div>
          <ul>
            <template x-for="(zone, i) in zones.draft.zones" :key="zone.key">
              <li class="flex flex-wrap items-center gap-md border-b border-hairline-divider px-lg py-md last:border-0">
                <input type="text" maxlength="40" x-model="zone.name" @input="zones.dirty = true" :disabled="!can('billing.plans')" placeholder="Zone name"
                       aria-label="Zone name"
                       class="h-[40px] w-[170px] rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                <label class="flex items-center gap-xs text-bodysm text-ink-secondary">
                  <input type="number" min="-90" max="300" step="1" x-model.number="zone.percent" @input="zones.dirty = true" :disabled="!can('billing.plans')"
                         aria-label="Percent"
                         class="h-[40px] w-[90px] rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                  %
                </label>
                <label class="flex items-center gap-xs text-bodysm text-ink">
                  <input type="radio" name="zone-default" :checked="zone.is_default" @change="setDefaultZone(i)" :disabled="!can('billing.plans')" class="h-4 w-4 accent-[#D6202B]">
                  Default
                </label>
                <span class="min-w-0 flex-1 text-caption text-ink-secondary">
                  <template x-for="p in (zones.data?.plans || [])" :key="p.audience + p.name">
                    <span class="mr-md inline-block">
                      <span x-text="p.name"></span>
                      <b class="text-ink" x-text="zonePrice(p.price_paise, zone.percent)"></b>
                    </span>
                  </template>
                </span>
                <button type="button" x-show="can('billing.plans') && !zone.is_default" @click="removeZone(i)" aria-label="Delete zone" title="Delete zone"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted hover:bg-danger-bg hover:text-danger">
                  <span x-html="ICONS.trash" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                </button>
              </li>
            </template>
          </ul>
        </section>

        {{-- 2. States and districts --}}
        <section class="rounded-card bg-surface border-hair border-hairline shadow-card">
          <div class="flex flex-wrap items-start justify-between gap-md border-b border-hairline-divider px-lg py-md">
            <div class="min-w-0">
              <span class="block text-kicker text-ink-secondary">2 · STATES &amp; DISTRICTS</span>
              <span class="block text-caption text-ink-muted">Pick a zone for each state — all its districts follow. Open a state to put single districts in another zone.</span>
            </div>
            <input type="search" x-model="zones.q" placeholder="Search a state or district…" aria-label="Search a state or district"
                   class="h-[40px] w-full max-w-[260px] rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
          </div>
          <ul>
            <template x-for="state in zoneStates()" :key="state">
              <li class="border-b border-hairline-divider last:border-0">
                <div class="flex flex-wrap items-center gap-md px-lg py-sm">
                  <button type="button" @click="zones.open[state] = !zones.open[state]" class="flex min-w-0 flex-1 items-center gap-sm text-left"
                          :aria-expanded="!!(zones.open[state] || zones.q)">
                    <span class="text-ink-muted transition-transform" :class="(zones.open[state] || zones.q) && 'rotate-90'" x-html="ICONS.chevronRight"></span>
                    <span class="text-bodysm font-semibold text-ink" x-text="state"></span>
                    <span class="text-caption text-ink-muted" x-text="(zones.data.states[state] || []).length + ' districts'"></span>
                    <span x-show="districtOverrides(state)" class="rounded-full bg-primary-light px-sm py-[1px] text-[11px] font-semibold text-primary-dark"
                          x-text="districtOverrides(state) + ' in another zone'"></span>
                  </button>
                  <select :value="stateZone(state)" @change="setStateZone(state, $event.target.value)" :disabled="!can('billing.plans')"
                          :aria-label="'Zone for ' + state"
                          class="h-[38px] min-w-[190px] rounded-field bg-surface-muted px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                    <template x-for="zone in zones.draft.zones" :key="'s' + zone.key">
                      <option :value="zone.key" :selected="zone.key === stateZone(state)" x-text="zoneText(zone.key)"></option>
                    </template>
                  </select>
                </div>
                <div x-show="zones.open[state] || zones.q" class="grid gap-x-lg gap-y-xs bg-canvas-alt px-lg py-sm pl-[44px] sm:grid-cols-2 xl:grid-cols-3">
                  <template x-for="d in zoneDistricts(state)" :key="state + d">
                    <label class="flex items-center justify-between gap-sm py-[2px]">
                      <span class="truncate text-bodysm" :class="districtZone(state, d) ? 'font-semibold text-primary-dark' : 'text-ink'" x-text="d"></span>
                      <select :value="districtZone(state, d)" @change="setDistrictZone(state, d, $event.target.value)" :disabled="!can('billing.plans')"
                              :aria-label="'Zone for ' + d"
                              class="h-[32px] w-[170px] shrink-0 rounded-field bg-surface px-xs text-caption text-ink border-hair border-hairline outline-none focus:border-primary">
                        <option value="" :selected="!districtZone(state, d)">Same as state</option>
                        <template x-for="zone in zones.draft.zones" :key="'d' + zone.key">
                          <option :value="zone.key" :selected="zone.key === districtZone(state, d)" x-text="zoneText(zone.key)"></option>
                        </template>
                      </select>
                    </label>
                  </template>
                </div>
              </li>
            </template>
            <li x-show="!zoneStates().length" class="px-lg py-lg text-bodysm text-ink-muted">No state or district matches.</li>
          </ul>
        </section>

        {{-- Save --}}
        <div class="sticky bottom-md z-10 flex flex-wrap items-center justify-end gap-md rounded-card bg-surface px-lg py-md shadow-card border-hair border-hairline"
             x-show="can('billing.plans')">
          <span class="mr-auto text-caption" :class="zones.dirty ? 'font-semibold text-warning' : 'text-ink-muted'"
                x-text="zones.dirty ? 'You have changes that are not saved yet.' : 'Saved prices are live on the website and the app.'"></span>
          <button type="button" @click="loadZones()" x-show="zones.dirty" class="wa-btn-ghost-sm">Discard</button>
          <button type="button" @click="saveZones()" :disabled="zones.saving || !zones.dirty" class="wa-btn-sm"
                  x-text="zones.saving ? 'Saving…' : 'Save district prices'"></button>
        </div>

        {{-- 3. Check a price --}}
        <section class="rounded-card bg-surface border-hair border-hairline shadow-card">
          <div class="border-b border-hairline-divider px-lg py-md">
            <span class="block text-kicker text-ink-secondary">3 · CHECK A PRICE</span>
            <span class="block text-caption text-ink-muted">What each plan costs in a district, as saved — exactly what the website and the app charge there.</span>
          </div>
          <form class="flex flex-wrap items-end gap-md p-lg" @submit.prevent="checkZonePrice()">
            <label class="block">
              <span class="block text-caption text-ink-muted">State</span>
              <select x-model="zones.check.state" @change="zones.check.district = ''"
                      class="mt-xs h-[42px] w-[220px] rounded-field bg-surface-muted px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                <option value="">Pick a state</option>
                <template x-for="s in Object.keys(zones.data.states)" :key="'c' + s"><option :value="s" x-text="s"></option></template>
              </select>
            </label>
            <label class="block">
              <span class="block text-caption text-ink-muted">District</span>
              <select x-model="zones.check.district" :disabled="!zones.check.state"
                      class="mt-xs h-[42px] w-[220px] rounded-field bg-surface-muted px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                <option value="">Whole state</option>
                <template x-for="d in (zones.data.states[zones.check.state] || [])" :key="'cd' + d"><option :value="d" x-text="d"></option></template>
              </select>
            </label>
            <button type="submit" class="wa-btn-sm" :disabled="!zones.check.state || zones.check.busy" x-text="zones.check.busy ? 'Checking…' : 'Check price'"></button>
          </form>
          <template x-if="zones.check.result">
            <div class="border-t border-hairline-divider p-lg">
              <p class="text-bodysm text-ink">
                <b x-text="(zones.check.result.place?.district ? zones.check.result.place.district + ', ' : '') + (zones.check.result.place?.state || '')"></b>
                <span class="text-ink-secondary" x-text="' is in the ' + (zones.check.result.place?.zone || '') + ' zone.'"></span>
              </p>
              <div class="mt-sm grid gap-md sm:grid-cols-2">
                <template x-for="side in planSides" :key="'chk-' + side.key">
                  <div>
                    <span class="block text-kicker text-ink-secondary" x-text="side.title"></span>
                    <ul class="mt-xs space-y-xs">
                      <template x-for="p in zones.check.result.plans[side.key]" :key="p.id">
                        <li class="flex flex-wrap items-baseline gap-sm text-bodysm">
                          <span class="font-semibold text-ink" x-text="p.name"></span>
                          <span class="font-semibold text-primary-dark" x-text="p.price_label"></span>
                          <span class="text-caption text-ink-muted" x-text="'(plan price ' + p.base_price_label + ')'"></span>
                        </li>
                      </template>
                    </ul>
                  </div>
                </template>
              </div>
            </div>
          </template>
        </section>

        {{-- 4. Location check --}}
        <section class="rounded-card bg-surface border-hair border-hairline shadow-card">
          <div class="border-b border-hairline-divider px-lg py-md">
            <span class="block text-kicker text-ink-secondary">4 · LOCATION CHECK</span>
            <span class="block text-caption text-ink-muted"
                  x-text="'Buyers whose address did not give a clear district. District not found → priced by the state (or the plan price, never cheaper). Pincode in another state → the higher price. District changed → the higher of old and new for ' + (zones.data.hold_days || 90) + ' days. Set the right district and it wins over all of that.'"></span>
          </div>
          <div class="flex flex-wrap items-center gap-sm px-lg pt-md">
            <template x-for="t in [['attention', 'Needs a look'], ['unclear', 'District not found'], ['mismatch', 'Mismatch'], ['changed', 'Changed district'], ['fixed', 'Set by admin'], ['all', 'All']]" :key="t[0]">
              <button type="button" @click="zones.locs.status = t[0]; loadPriceLocations()"
                      class="rounded-full px-md py-[5px] text-caption font-semibold border-hair"
                      :class="zones.locs.status === t[0] ? 'bg-ink text-surface border-ink' : 'bg-surface text-ink-secondary border-hairline hover:bg-surface-muted'">
                <span x-text="t[1]"></span>
                <span x-show="zones.locs.counts && zones.locs.counts[t[0]] !== undefined" x-text="' · ' + (zones.locs.counts?.[t[0]] ?? '')"></span>
              </button>
            </template>
            <input type="search" x-model="zones.locs.q" @keydown.enter="loadPriceLocations()" placeholder="Name, phone or district…" aria-label="Search buyers"
                   class="ml-auto h-[36px] w-full max-w-[240px] rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
          </div>
          <ul class="mt-sm">
            <template x-for="row in zones.locs.rows" :key="row.id">
              <li class="border-t border-hairline-divider px-lg py-md">
                <div class="flex flex-wrap items-start gap-md">
                  <div class="min-w-0 flex-1">
                    <p class="text-bodysm text-ink">
                      <b x-text="row.user.name || row.user.phone || 'User'"></b>
                      <span class="text-ink-muted" x-text="(row.user.name && row.user.phone ? ' · ' + row.user.phone : '') + ' · ' + (row.audience === 'recruiter' ? 'Employer' : 'Job seeker') + (row.company ? ' · ' + row.company : '')"></span>
                    </p>
                    <p class="mt-[2px] text-caption text-ink-secondary">
                      <span x-text="row.district || row.state ? ((row.district ? row.district + ', ' : '') + (row.state || '')) : 'No place'"></span>
                      <span x-show="row.zone" x-text="' → ' + row.zone + ' (' + row.zone_label + ')'"></span>
                    </p>
                    <p x-show="row.note" class="text-caption text-ink-muted" x-text="row.note"></p>
                    <p x-show="row.previous" class="text-caption text-warning"
                       x-text="'Was ' + row.previous + ' — the higher price applies till ' + row.held_until + '.'"></p>
                  </div>
                  <span class="rounded-full px-sm py-[1px] text-[11px] font-semibold"
                        :class="{ unclear: 'bg-surface-muted text-ink-secondary', mismatch: 'bg-danger-bg text-danger', fixed: 'bg-success-bg text-success', ok: 'bg-success-bg text-success' }[row.status]"
                        x-text="locationStatusText(row.status)"></span>
                  <div class="flex items-center gap-sm" x-show="can('billing.plans')">
                    <button type="button" @click="openLocationFix(row)" class="wa-btn-ghost-sm">Set district</button>
                    <button type="button" x-show="row.status === 'fixed'" @click="saveLocationFix(row.id)" class="wa-btn-ghost-sm">Use address again</button>
                  </div>
                </div>
                <template x-if="zones.locs.fix && zones.locs.fix.id === row.id">
                  <form class="mt-sm flex flex-wrap items-end gap-sm rounded-field bg-canvas-alt p-md" @submit.prevent="saveLocationFix()">
                    <label class="block">
                      <span class="block text-caption text-ink-muted">State</span>
                      <select x-model="zones.locs.fix.state" @change="zones.locs.fix.district = ''"
                              class="mt-xs h-[38px] w-[200px] rounded-field bg-surface px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                        <option value="">Pick a state</option>
                        <template x-for="s in Object.keys(zones.data.states)" :key="'f' + s"><option :value="s" :selected="s === zones.locs.fix.state" x-text="s"></option></template>
                      </select>
                    </label>
                    <label class="block">
                      <span class="block text-caption text-ink-muted">District</span>
                      <select x-model="zones.locs.fix.district" :disabled="!zones.locs.fix.state"
                              class="mt-xs h-[38px] w-[200px] rounded-field bg-surface px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                        <option value="">Whole state</option>
                        <template x-for="d in (zones.data.states[zones.locs.fix.state] || [])" :key="'fd' + d"><option :value="d" :selected="d === zones.locs.fix.district" x-text="d"></option></template>
                      </select>
                    </label>
                    <button type="submit" class="wa-btn-sm" :disabled="!zones.locs.fix.state || zones.locs.fix.saving" x-text="zones.locs.fix.saving ? 'Saving…' : 'Save'"></button>
                    <button type="button" @click="zones.locs.fix = null" class="wa-btn-ghost-sm">Cancel</button>
                  </form>
                </template>
              </li>
            </template>
            <li x-show="!zones.locs.busy && !zones.locs.rows.length" class="border-t border-hairline-divider px-lg py-lg text-bodysm text-ink-muted">Nothing here — every buyer’s district is clear.</li>
          </ul>
          <div x-show="zones.locs.meta && zones.locs.meta.total_pages > 1" class="flex items-center justify-end gap-sm border-t border-hairline-divider px-lg py-sm">
            <button type="button" class="wa-btn-ghost-sm" :disabled="zones.locs.meta?.page <= 1" @click="loadPriceLocations(zones.locs.meta.page - 1)">Previous</button>
            <span class="text-caption text-ink-muted" x-text="'Page ' + (zones.locs.meta?.page || 1) + ' of ' + (zones.locs.meta?.total_pages || 1)"></span>
            <button type="button" class="wa-btn-ghost-sm" :disabled="zones.locs.meta?.page >= zones.locs.meta?.total_pages" @click="loadPriceLocations(zones.locs.meta.page + 1)">Next</button>
          </div>
        </section>
      </div>
    </template>
  </div>
</template>
