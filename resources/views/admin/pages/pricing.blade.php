{{--
  Plans & pricing — the paid plans of each side (any number: add, edit,
  switch on/off, delete one nobody bought), and the free limits. Prices are
  in rupees and include GST. Changes go live on the website and the app on
  their next request; whoever bought a plan keeps it as bought.
--}}
<template x-if="view === 'pricing'">
  <div class="animate-enter-up" x-init="loadPricing()">
    @include('admin.partials.page-header', [
      'kicker' => 'Plans & pricing',
      'title' => 'Plans & pricing',
      'description' => 'Create and manage the paid plans for employers and job seekers, and what they get free. Prices include GST. Changes go live on the website and the app at once.',
    ])

    <template x-if="pricing.busy && !pricing.form">
      @include('admin.partials.loading-panel', ['label' => 'Loading plans…'])
    </template>

    <template x-if="pricing.form">
      <div class="space-y-xl">

        {{-- The paid plans of each side --}}
        <div class="grid gap-xl xl:grid-cols-2">
          <template x-for="side in planSides" :key="side.key">
            <section class="rounded-card bg-surface border-hair border-hairline shadow-card">
              <div class="flex items-start justify-between gap-md border-b border-hairline-divider px-lg py-md">
                <div class="min-w-0">
                  <span class="block text-kicker text-ink-secondary" x-text="side.title"></span>
                  <span class="block text-caption text-ink-muted" x-text="side.hint"></span>
                </div>
                <div class="flex shrink-0 flex-wrap items-center justify-end gap-xs">
                  <button type="button" x-show="can('billing.plans') && pricing.plans[side.key].length > 1" @click="sortPlansByPrice(side.key)"
                          :disabled="pricing.rowBusy" title="Show these plans cheapest first, on the website and in the app"
                          class="wa-btn-ghost-sm">&#8593; Cheapest first</button>
                  <button type="button" x-show="can('billing.plans')" @click="openPlanEditor(side.key)" class="wa-btn-sm">
                    <span x-html="ICONS.plus" class="[&>svg]:h-4 [&>svg]:w-4"></span> Add plan
                  </button>
                </div>
              </div>

              <template x-if="!pricing.plans[side.key].length">
                <p class="px-lg py-lg text-bodysm text-ink-muted">No plans yet — add one.</p>
              </template>

              <ul>
                <template x-for="(plan, i) in pricing.plans[side.key]" :key="plan.id">
                  <li class="flex flex-wrap items-center gap-md border-b border-hairline-divider px-lg py-md last:border-0"
                      :class="!plan.is_active && 'bg-canvas-alt'">
                    {{-- Position: the order users see these plans in (website and app). --}}
                    <div class="flex shrink-0 items-center gap-xs">
                      <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-surface-muted text-caption font-semibold text-ink-secondary"
                            x-text="i + 1" :title="'Shown at position ' + (i + 1)"></span>
                      <button type="button" x-show="can('billing.plans') && i > 0" @click="movePlan(side.key, i, 'top')" :disabled="pricing.rowBusy"
                              aria-label="Move to top" title="Move to top"
                              class="inline-flex h-7 items-center justify-center rounded px-xs text-[11px] font-semibold text-ink-muted hover:bg-surface-muted hover:text-ink disabled:opacity-30">Top</button>
                      <div class="flex flex-col" x-show="can('billing.plans') && pricing.plans[side.key].length > 1">
                        <button type="button" @click="movePlan(side.key, i, -1)" :disabled="i === 0 || pricing.rowBusy"
                                aria-label="Move up" title="Move up"
                                class="inline-flex h-[18px] w-7 items-center justify-center rounded text-ink-muted hover:bg-surface-muted hover:text-ink disabled:opacity-30">&#9650;</button>
                        <button type="button" @click="movePlan(side.key, i, 1)" :disabled="i === pricing.plans[side.key].length - 1 || pricing.rowBusy"
                                aria-label="Move down" title="Move down"
                                class="inline-flex h-[18px] w-7 items-center justify-center rounded text-ink-muted hover:bg-surface-muted hover:text-ink disabled:opacity-30">&#9660;</button>
                      </div>
                    </div>
                    <div class="min-w-0 flex-1">
                      <div class="flex flex-wrap items-center gap-xs">
                        <span class="text-bodysm font-semibold text-ink" x-text="plan.name"></span>
                        <span x-show="plan.is_popular" class="rounded-full bg-primary-light px-sm py-[1px] text-[11px] font-semibold text-primary-dark">Popular</span>
                        <span class="rounded-full px-sm py-[1px] text-[11px] font-semibold"
                              :class="plan.is_active ? 'bg-success-bg text-success' : 'bg-surface-muted text-ink-muted'"
                              x-text="plan.is_active ? 'Active' : 'Inactive'"></span>
                      </div>
                      <p class="mt-[2px] text-caption text-ink-secondary">
                        <span class="font-semibold text-ink" x-text="plan.price_label"></span>
                        <span x-text="' · ' + plan.days + ' days'"></span>
                        <span x-show="side.key === 'recruiter'" x-text="' · ' + (plan.job_posts ? plan.job_posts + ' job posts' : 'unlimited job posts')"></span>
                        <span x-show="side.key === 'jobSeeker'" x-text="' · unlimited applications' + (plan.includes_resume ? ' · resume included' : '')"></span>
                      </p>
                      <p class="text-caption text-ink-muted" x-text="plan.sold ? plan.sold + ' bought' : 'Not bought yet'"></p>
                    </div>
                    <div class="flex shrink-0 items-center gap-sm" x-show="can('billing.plans')">
                      <button type="button" @click="openPlanEditor(side.key, plan)" class="wa-btn-ghost-sm">Edit</button>
                      <button type="button" @click="togglePlanActive(plan)" :disabled="pricing.rowBusy === plan.id" class="wa-btn-ghost-sm"
                              :class="plan.is_active && '!border-danger !text-danger hover:!bg-danger-bg'"
                              x-text="plan.is_active ? 'Deactivate' : 'Activate'"></button>
                      <button type="button" x-show="!plan.sold" @click="deletePlan(plan)" :disabled="pricing.rowBusy === plan.id"
                              title="Delete" aria-label="Delete plan"
                              class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted transition-colors hover:bg-danger-bg hover:text-danger">
                        <span x-html="ICONS.trash" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                      </button>
                    </div>
                  </li>
                </template>
              </ul>
            </section>
          </template>
        </div>
        <p class="-mt-md text-caption text-ink-muted">
          A deactivated plan is no longer sold; whoever bought it keeps it until it ends. A plan anyone has bought cannot be deleted — deactivate it instead.
          Payments already opened keep the price they were opened at.
          <b>District prices:</b> a plan can cost more or less by district — set it in <a href="#/priceZones" class="font-semibold text-primary underline">District prices</a>.
        </p>

        {{-- Free limits and the rest --}}
        <section class="rounded-card bg-surface border-hair border-hairline shadow-card">
          <div class="border-b border-hairline-divider px-lg py-md">
            <span class="block text-kicker text-ink-secondary">FREE PLAN &amp; OTHER SETTINGS</span>
            <span class="block text-caption text-ink-muted">What everyone gets before buying a plan, how long a job stays live, and the one-off resume price.</span>
          </div>
          <div class="grid gap-md p-lg sm:grid-cols-2 lg:grid-cols-4">
            <label class="block">
              <span class="block text-caption text-ink-muted">Free job posts per employer</span>
              <input type="number" min="0" step="1" :disabled="!can('billing.plans')" x-model.number="pricing.form.recruiter_free_jobs"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
            </label>
            <label class="block">
              <span class="block text-caption text-ink-muted">Each job stays live (days)</span>
              <input type="number" min="1" step="1" :disabled="!can('billing.plans')" x-model.number="pricing.form.job_live_days"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
            </label>
            <label class="block">
              <span class="block text-caption text-ink-muted">Free applications per job seeker</span>
              <input type="number" min="0" step="1" :disabled="!can('billing.plans')" x-model.number="pricing.form.seeker_free_applications"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
            </label>
            <label class="block">
              <span class="block text-caption text-ink-muted">Watermark-free resume ₹ (incl. GST)</span>
              <input type="number" min="1" step="1" :disabled="!can('billing.plans')" x-model.number="pricing.form.resume_price"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
            </label>
          </div>
          <div class="flex justify-end border-t border-hairline-divider px-lg py-md" x-show="can('billing.plans')">
            <button type="button" @click="savePricing()" :disabled="pricing.saving" class="wa-btn-sm" x-text="pricing.saving ? 'Saving…' : 'Save settings'"></button>
          </div>
        </section>
      </div>
    </template>

    {{-- Add / edit a plan --}}
    <template x-if="pricing.edit">
      <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-md sm:items-center"
           @keydown.escape.window="pricing.edit = null" @click.self="pricing.edit = null">
        <div class="w-full max-w-[520px] rounded-card bg-surface shadow-card" role="dialog" aria-modal="true">
          <div class="flex items-center justify-between border-b border-hairline-divider px-lg py-md">
            <div>
              <span class="block text-kicker text-ink-secondary" x-text="pricing.edit.audience === 'recruiter' ? 'EMPLOYER PLAN' : 'JOB SEEKER PLAN'"></span>
              <h2 class="text-h3 text-ink" x-text="pricing.edit.id ? 'Edit plan' : 'Add a plan'"></h2>
            </div>
            <button type="button" @click="pricing.edit = null" aria-label="Close"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted hover:bg-surface-muted">
              <span x-html="ICONS.x" class="[&>svg]:h-5 [&>svg]:w-5"></span>
            </button>
          </div>

          <form class="space-y-md px-lg py-lg" @submit.prevent="savePlan()">
            <label class="block">
              <span class="block text-caption text-ink-muted">Plan name</span>
              <input type="text" maxlength="30" required x-model="pricing.edit.name" placeholder="e.g. Starter, Monthly, Pro"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
            </label>
            <div class="grid gap-md sm:grid-cols-2">
              <label class="block">
                <span class="block text-caption text-ink-muted">Price ₹ (incl. GST)</span>
                <input type="number" min="1" step="1" required x-model.number="pricing.edit.price"
                       class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
              </label>
              <label class="block">
                <span class="block text-caption text-ink-muted">Duration (days)</span>
                <input type="number" min="1" max="366" step="1" required x-model.number="pricing.edit.days"
                       class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
              </label>
            </div>

            <template x-if="pricing.edit.audience === 'recruiter'">
              <div>
                <span class="block text-caption text-ink-muted">Job posts in this plan</span>
                <div class="mt-xs flex flex-wrap items-center gap-md">
                  <label class="inline-flex items-center gap-xs text-bodysm text-ink">
                    <input type="radio" name="plan-posts" :checked="pricing.edit.unlimited" @change="pricing.edit.unlimited = true" class="h-4 w-4 accent-[#D6202B]"> Unlimited
                  </label>
                  <label class="inline-flex items-center gap-xs text-bodysm text-ink">
                    <input type="radio" name="plan-posts" :checked="!pricing.edit.unlimited" @change="pricing.edit.unlimited = false" class="h-4 w-4 accent-[#D6202B]"> Limited to
                  </label>
                  <input type="number" min="1" step="1" x-show="!pricing.edit.unlimited" x-model.number="pricing.edit.job_posts"
                         class="h-[38px] w-[100px] rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                  <span x-show="!pricing.edit.unlimited" class="text-bodysm text-ink-secondary">job posts</span>
                </div>
              </div>
            </template>
            <template x-if="pricing.edit.audience === 'jobSeeker'">
              <label class="flex items-center gap-sm text-bodysm text-ink">
                <input type="checkbox" x-model="pricing.edit.includes_resume" class="h-4 w-4 accent-[#D6202B]">
                Includes the watermark-free resume
              </label>
            </template>

            <label class="block">
              <span class="block text-caption text-ink-muted">Extra lines on the plan card (optional, one per line)</span>
              <textarea rows="3" x-model="pricing.edit.featuresText" placeholder="e.g. Priority support"
                        class="mt-xs w-full rounded-field bg-surface-muted px-md py-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary"></textarea>
            </label>

            <div class="flex flex-wrap items-center gap-lg">
              <label class="flex items-center gap-sm text-bodysm text-ink">
                <input type="checkbox" x-model="pricing.edit.is_active" class="h-4 w-4 accent-[#D6202B]"> Active (on sale)
              </label>
              <label class="flex items-center gap-sm text-bodysm text-ink">
                <input type="checkbox" x-model="pricing.edit.is_popular" class="h-4 w-4 accent-[#D6202B]"> Mark as Popular
              </label>
              <label class="flex items-center gap-sm text-bodysm text-ink">
                Order
                <input type="number" min="0" step="1" x-model.number="pricing.edit.sort_order"
                       class="h-[34px] w-[70px] rounded-field bg-surface-muted px-sm text-input text-ink border-hair border-hairline outline-none focus:border-primary">
              </label>
            </div>

            <p class="rounded-field bg-canvas-alt px-md py-sm text-caption text-ink-secondary" x-text="planEditorSummary()"></p>

            <div class="flex justify-end gap-sm pt-xs">
              <button type="button" @click="pricing.edit = null" class="wa-btn-ghost-sm">Cancel</button>
              <button type="submit" :disabled="pricing.editSaving" class="wa-btn-sm"
                      x-text="pricing.editSaving ? 'Saving…' : (pricing.edit.id ? 'Save plan' : 'Add plan')"></button>
            </div>
          </form>
        </div>
      </div>
    </template>
  </div>
</template>
