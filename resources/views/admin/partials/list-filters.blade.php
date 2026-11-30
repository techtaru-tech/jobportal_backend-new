{{--
  State, city and date filters, the same on every admin list
  (server side: Admin\Concerns\AdminListFilters).

  $s       the list's state object in admin.js (needs region, city, from, to)
  $loader  the list's load function
  $dates   what the dates are of, e.g. "Joined" or "Posted"
--}}
<div class="contents" x-init="ensurePlaces()">
  <div class="relative">
    <select x-model="{{ $s }}.region" @change="{{ $s }}.city = ''; {{ $loader }}(1)" aria-label="State"
            class="h-[46px] w-[170px] cursor-pointer appearance-none rounded-field bg-surface-muted px-md pr-10 text-input text-ink border-hair border-hairline outline-none transition-[border-color,box-shadow] duration-micro focus:border-primary focus:shadow-glow">
      <option value="">All states</option>
      <template x-for="st in Object.keys(places)" :key="st">
        <option :value="st" x-text="st" :selected="st === {{ $s }}.region"></option>
      </template>
    </select>
    <span x-html="ICONS.chevronDown" aria-hidden="true" class="pointer-events-none absolute right-md top-1/2 -translate-y-1/2 [&>svg]:h-5 [&>svg]:w-5 text-ink-muted"></span>
  </div>
  <div class="relative" x-show="{{ $s }}.region">
    <select x-model="{{ $s }}.city" @change="{{ $loader }}(1)" aria-label="City"
            class="h-[46px] w-[170px] cursor-pointer appearance-none rounded-field bg-surface-muted px-md pr-10 text-input text-ink border-hair border-hairline outline-none transition-[border-color,box-shadow] duration-micro focus:border-primary focus:shadow-glow">
      <option value="">All cities</option>
      <template x-for="c in (places[{{ $s }}.region] || [])" :key="c">
        <option :value="c" x-text="c" :selected="c === {{ $s }}.city"></option>
      </template>
    </select>
    <span x-html="ICONS.chevronDown" aria-hidden="true" class="pointer-events-none absolute right-md top-1/2 -translate-y-1/2 [&>svg]:h-5 [&>svg]:w-5 text-ink-muted"></span>
  </div>
  <div class="flex items-center gap-xs">
    <span class="text-caption text-ink-muted whitespace-nowrap">{{ $dates }}</span>
    <input type="date" x-model="{{ $s }}.from" @change="{{ $loader }}(1)" aria-label="{{ $dates }} from" title="From"
           class="h-[46px] w-[150px] rounded-field bg-surface-muted px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary focus:shadow-glow">
    <span class="text-caption text-ink-muted">to</span>
    <input type="date" x-model="{{ $s }}.to" @change="{{ $loader }}(1)" aria-label="{{ $dates }} to" title="To"
           class="h-[46px] w-[150px] rounded-field bg-surface-muted px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary focus:shadow-glow">
  </div>
  <button type="button" x-show="{{ $s }}.region || {{ $s }}.from || {{ $s }}.to"
          @click="Object.assign({{ $s }}, { region: '', city: '', from: '', to: '' }); {{ $loader }}(1)"
          class="text-bodysm font-semibold text-primary-dark hover:underline">Clear place &amp; dates</button>
</div>
