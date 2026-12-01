{{--
  The shared shape of every list page: a search box, an optional filter row, a
  table, and pagination — wired to the API's `{data, meta}` envelope once
  instead of five times.

  Every branch renders inside the same bordered shell, so the frame stays put
  and only its contents swap: the table does not appear to pop into existence
  once the request lands. A refetch keeps the current rows on screen and dims
  them rather than dropping back to skeletons — losing your place in a queue on
  every filter change is worse than half a second of stale data.

  `state`, `loader` and `cols` name the Alpine pieces; `slot` is the <tbody>.
--}}
<div>
  {{-- Search, then a "Filters" button: the filters sit in a panel that
       opens under it, so they do not push the list off the screen. --}}
  <div class="mb-lg">
  <div class="flex flex-wrap items-center gap-sm">
    @if (($showSearch ?? true))
      <div class="relative w-full sm:max-w-sm">
        <span x-html="ICONS.search" aria-hidden="true"
              class="pointer-events-none absolute left-md top-1/2 -translate-y-1/2 [&>svg]:h-[18px] [&>svg]:w-[18px] text-ink-muted"></span>
        {{-- The debounce sits on the fetch, not the model: debouncing the
             model while @input fetched at once sent the *previous* query, so
             the last characters typed were never searched for. --}}
        <input type="search" x-model="{{ $state }}.q" @input.debounce.400ms="{{ $loader }}(1)"
               placeholder="{{ $placeholder ?? 'Search…' }}"
               class="w-full h-[46px] rounded-field bg-surface-muted pl-[42px] pr-md text-input text-ink placeholder:text-ink-muted
                      border-hair border-transparent outline-none transition-[border-color,box-shadow] duration-micro
                      focus:border-focus focus:border-primary focus:shadow-glow
                      [&::-webkit-search-cancel-button]:appearance-none">
      </div>
    @endif
    @if (! empty($filters))
      <button type="button" @click="filtersOpen['{{ $state }}'] = !filtersOpen['{{ $state }}']"
              :aria-expanded="!!filtersOpen['{{ $state }}']"
              :class="filtersOpen['{{ $state }}'] || activeFilterCount({{ $state }}) ? 'border-primary bg-primary-light text-primary-dark' : 'border-hairline bg-surface-muted text-ink hover:bg-hairline'"
              class="inline-flex h-[46px] shrink-0 items-center gap-sm rounded-field border-hair px-md text-input font-semibold transition-colors duration-micro">
        <span x-html="ICONS.filter" aria-hidden="true" class="[&>svg]:h-[18px] [&>svg]:w-[18px]"></span>
        Filters
        <span x-show="activeFilterCount({{ $state }})" x-text="activeFilterCount({{ $state }})"
              class="inline-flex min-w-[20px] items-center justify-center rounded-full bg-primary px-[6px] text-caption font-semibold text-ink-onPrimary"></span>
        <span x-html="ICONS.chevronDown" aria-hidden="true" class="[&>svg]:h-4 [&>svg]:w-4 transition-transform duration-micro"
              :class="filtersOpen['{{ $state }}'] && 'rotate-180'"></span>
      </button>
      <button type="button" x-show="activeFilterCount({{ $state }})" @click="clearFilters({{ $state }}, '{{ $loader }}')"
              class="text-bodysm font-semibold text-primary-dark hover:underline">Clear filters</button>
    @endif
  </div>
  @if (! empty($filters))
    <div x-show="filtersOpen['{{ $state }}']" x-transition.opacity.duration.150ms
         class="mt-sm flex flex-wrap items-center gap-sm rounded-card border-hair border-hairline bg-surface p-md shadow-card">{!! $filters !!}</div>
  @endif
  </div>

  <div :class="{{ $state }}.busy && {{ $state }}.data.length && 'pointer-events-none opacity-60 transition-opacity duration-component'"
       class="overflow-hidden rounded-card border-hair border-hairline bg-surface">

    <template x-if="{{ $state }}.busy && !{{ $state }}.data.length">
      @include('admin.partials.skeleton-table', ['cols' => $cols ?? 5])
    </template>

    <template x-if="{{ $state }}.error && !{{ $state }}.data.length">
      @include('admin.partials.empty-state', [
        'tone' => 'error', 'icon' => 'alert', 'title' => 'Something went wrong',
        'message' => 'That did not load. Please try again.',
      ])
    </template>

    <template x-if="!{{ $state }}.busy && !{{ $state }}.error && !{{ $state }}.data.length">
      @include('admin.partials.empty-state', [
        'icon' => 'search', 'title' => $emptyTitle ?? 'Nothing here yet',
        'message' => $emptyMessage ?? 'Try a different search or filter.',
      ])
    </template>

    <template x-if="{{ $state }}.data.length">
      <div>
        <div class="thin-scrollbar overflow-x-auto">
          <table class="w-full border-collapse text-left">
            {{-- Sticky header: a queue is often hundreds of rows, and losing the
                 column labels three screens down is what makes an operator
                 scroll back up to remember which number is which. --}}
            <thead class="sticky top-0 z-10 bg-surface">
              <tr>{!! $head !!}</tr>
            </thead>
            <tbody>{!! $body !!}</tbody>
          </table>
        </div>
        <div class="border-t border-hairline-divider">
          @include('admin.partials.pagination', ['state' => $state, 'loader' => $loader])
        </div>
      </div>
    </template>
  </div>
</div>
