{{-- Every field of a company (core/widgets/company_form_fields.dart), bound to
     the `co` / `coErrors` of Emp.companyForm(), which the page's component
     spreads in. No GST number, document or logo: the business document is
     asked for after a plan is paid for (checkout, Jobs, Companies). Used inline on Post a job and in the
     Companies add/edit dialog. No "Company type" either —
     each company an employer hires for is simply added as its own. Each block carries `data-field` so a failed
     submit can scroll to the first problem.
     @include('site.employer.partials.company-form', ['compact' => false]) --}}
<div class="space-y-lg">
  <div class="grid gap-lg">
    <div data-field="co.name">@include('site.ui.input', ['label' => 'Company name', 'model' => 'co.name', 'placeholder' => 'Enter your company name', 'required' => true, 'attrs' => 'maxlength=150', 'error' => 'coErrors.name'])</div>
    <div data-field="co.email">@include('site.ui.input', ['label' => 'Company email', 'model' => 'co.email', 'type' => 'email', 'placeholder' => 'Enter your company email', 'required' => true, 'attrs' => 'autocomplete=email', 'error' => 'coErrors.email'])</div>
  </div>

  <div class="grid gap-lg">
    {{-- An open list: pick one, or add your own (≤ 40 characters). Industries used on
         earlier companies are offered back (coIndustries). --}}
    <div data-field="co.industry">@include('site.ui.combo', ['label' => 'Industry', 'model' => 'co.industry', 'items' => 'coIndustries()', 'placeholder' => 'Select or add your industry', 'attrs' => 'maxlength=40', 'error' => 'coErrors.industry'])</div>
    <div data-field="co.size">
      <span class="wa-label">Company size @include('site.ui.mark', ['required' => true])</span>
      <div class="grid grid-cols-3 gap-sm">
        <template x-for="s in coSizes()" :key="s">
          <button type="button" @click="co.size = s; coErrors.size = ''"
                  :class="co.size === s ? 'border-primary bg-primary-light text-primary-dark' : 'border-hairline bg-surface-muted text-ink hover:bg-hairline/60'"
                  class="rounded-field border-chip px-xs py-[7px] text-center transition-colors">
            <span class="mx-auto mb-[2px] block w-fit [&>svg]:h-[18px] [&>svg]:w-[18px]" :class="co.size === s ? 'text-primary' : 'text-ink-muted'" x-html="ICONS[Inthes.chipIcon('size', s)]"></span>
            <span class="block text-bodysm font-semibold" x-text="s"></span>
            <span class="block text-[10.5px] leading-tight text-ink-secondary" x-text="SIZE_HINTS[s] || ''"></span>
          </button>
        </template>
      </div>
      <p x-show="coErrors.size" x-text="coErrors.size" class="wa-error"></p>
    </div>
  </div>

  @include('site.ui.textarea', ['label' => 'About the company', 'model' => 'co.about', 'rows' => 3, 'max' => 400, 'placeholder' => 'What you do, and why candidates should join…'])

  <div class="grid gap-lg">
    {{-- Picked, never typed: district prices read these two. --}}
    <div class="grid gap-lg sm:grid-cols-2">
      <div data-field="co.state">@include('site.ui.select', ['label' => 'State', 'model' => 'co.state', 'items' => "Inthes.opt('states')", 'placeholder' => 'Select state', 'required' => true, 'error' => 'coErrors.state', 'icon' => 'map'])</div>
      <div data-field="co.city" x-effect="const l = Inthes.citiesOf(co.state); if (co.city && (!co.state || (l.length && !l.includes(co.city)))) co.city = ''">@include('site.ui.select', ['label' => 'District / city', 'model' => 'co.city', 'items' => 'Inthes.citiesOf(co.state)', 'placeholder' => 'Select district', 'required' => true, 'error' => 'coErrors.city', 'disabled' => '!co.state', 'icon' => 'mapPin'])</div>
    </div>
    @include('site.ui.input', ['label' => 'Address', 'model' => 'co.address', 'placeholder' => 'Building, area, city, state', 'attrs' => 'maxlength=255'])
    <div data-field="co.website">@include('site.ui.input', ['label' => 'Website', 'model' => 'co.website', 'placeholder' => 'www.yourcompany.com', 'attrs' => 'inputmode=url', 'error' => 'coErrors.website'])</div>
  </div>
</div>
