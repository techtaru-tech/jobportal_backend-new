{{--
  Employers, and the verification queue.

  Verification is not a badge — `JobPosting::isPubliclyVisible()` gates on it,
  so approving here is what makes an employer's postings reachable at all.
  The detail page states that number up front: the difference between an admin
  approving a record and an admin knowing they are publishing three jobs.
--}}
<template x-if="view === 'organisations'">
  <div class="animate-enter-up" x-init="loadOrgs()">
    @include('admin.partials.page-header', [
      'kicker' => 'Companies',
      'title' => 'Companies',
      'description' => 'Step 1: check the company document and verify the company. Step 2: approve its jobs — from its page or the Job postings tab.',
    ])

    {{-- Companies that have not uploaded their document: send them an app
         notification asking for it — the ones ticked in the list, or all of
         them (within the list's filters). --}}
    <template x-if="canWrite && orgNoDocCount">
      <div class="mb-lg rounded-card bg-surface border-hair border-hairline shadow-card p-lg">
        <div class="flex flex-wrap items-start justify-between gap-md">
          <div class="min-w-0">
            <h2 class="text-h3 text-ink">Ask for company documents</h2>
            <p class="mt-[2px] text-bodysm text-ink-secondary">
              <span class="font-semibold text-ink" x-text="fmtNumber(orgNoDocCount)"></span>
              <span x-text="orgNoDocCount === 1 ? 'company has' : 'companies have'"></span>
              not uploaded their document. Tick them in the list below, or send to all — they get a notification on the app.
            </p>
          </div>
          <button type="button" @click="orgRemind.open = !orgRemind.open" class="wa-btn-ghost-sm"
                  x-text="orgRemind.open ? 'Use the standard message' : 'Write your own message'"></button>
        </div>
        <template x-if="orgRemind.open">
          <div class="mt-md">
            <textarea x-model="orgRemind.message" rows="3" maxlength="300"
                      placeholder="Please upload the business document for {company} (GST certificate, shop licence or registration) so your company can be verified and your jobs go live."
                      class="w-full rounded-field border-hair border-hairline bg-surface-muted px-md py-sm text-input text-ink outline-none focus:border-primary focus:shadow-glow"></textarea>
            <p class="mt-[2px] text-caption text-ink-muted">{company} becomes each company's name.</p>
          </div>
        </template>
        <div class="mt-md flex flex-wrap items-center gap-sm">
          <button type="button" class="wa-btn-sm" :disabled="!orgs.picked.length || orgRemind.sending" @click="remindOrgs(false)">
            <span x-html="ICONS.send" class="[&>svg]:h-4 [&>svg]:w-4"></span>
            <span x-text="'Send to selected (' + orgs.picked.length + ')'"></span>
          </button>
          <button type="button" class="wa-btn-ghost-sm" :disabled="orgRemind.sending" @click="remindOrgs(true)"
                  x-text="activeFilterCount(orgs) ? 'Send to all without a document in this list' : 'Send to all ' + fmtNumber(orgNoDocCount)"></button>
          <button type="button" x-show="orgs.picked.length" @click="orgs.picked = []" class="text-bodysm text-ink-secondary hover:underline">Clear selection</button>
          <span x-show="orgRemind.sending" class="text-caption text-ink-muted">Sending…</span>
        </div>
      </div>
    </template>

    @include('admin.partials.list-shell', [
      'state' => 'orgs',
      'loader' => 'loadOrgs',
      'cols' => 5,
      'placeholder' => 'Search name, GST or address…',
      'emptyTitle' => 'No companies match',
      'emptyMessage' => 'Try a different search or filter.',
      'filters' => '
        <div class="relative">
          <select x-model="orgs.state" @change="loadOrgs(1)" aria-label="Review state"
                  class="h-[46px] w-[180px] cursor-pointer appearance-none rounded-field bg-surface-muted px-md pr-10 text-input text-ink border-hair border-hairline outline-none transition-[border-color,box-shadow] duration-micro focus:border-focus focus:border-primary focus:shadow-glow">
            <option value="">Any state</option>
            <option value="pending">Awaiting review</option>
            <option value="verified">Verified</option>
            <option value="no_document">No document</option>
          </select>
          <span x-html="ICONS.chevronDown" aria-hidden="true" class="pointer-events-none absolute right-md top-1/2 -translate-y-1/2 [&>svg]:h-5 [&>svg]:w-5 text-ink-muted"></span>
        </div>
        <button @click="orgs.dup = !orgs.dup; loadOrgs(1)"
                :class="orgs.dup ? \'border-primary bg-primary-light font-semibold text-primary-dark\' : \'border-transparent bg-surface-muted text-ink hover:bg-hairline\'"
                class="inline-flex shrink-0 items-center gap-xs rounded-chip border-chip px-lg py-sm text-chip whitespace-nowrap transition-colors duration-150">
          <span x-show="orgs.dup" x-html="ICONS.check" class="[&>svg]:h-[14px] [&>svg]:w-[14px] text-primary"></span>
          Duplicate GST
        </button>' . view('admin.partials.list-filters', ['s' => 'orgs', 'loader' => 'loadOrgs', 'dates' => 'Joined'])->render(),

      'head' => '
        <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted">COMPANY</th>
        <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted hidden md:table-cell">GST</th>
        <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted">REVIEW</th>
        <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted text-right">JOBS (LIVE / ALL)</th>
        <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted text-right hidden lg:table-cell">REGISTERED</th>',

      'body' => '
        <template x-for="row in orgs.data" :key="row.id">
          <tr @click="openOrganisation(row.id)"
              class="group border-b border-hairline-divider last:border-0 cursor-pointer transition-colors duration-micro hover:bg-canvas-alt">
            <td class="relative px-lg py-md align-middle text-bodysm text-ink">
              <span aria-hidden="true" class="absolute inset-y-0 left-0 w-[2px] origin-top scale-y-0 bg-primary transition-transform duration-micro ease-out group-hover:scale-y-100"></span>
              <div class="flex items-center gap-md">
                <input type="checkbox" x-show="canWrite" @click.stop :value="row.id" x-model="orgs.picked"
                       :disabled="row.review_state !== \'no_document\'"
                       :class="row.review_state === \'no_document\' ? \'\' : \'invisible\'"
                       aria-label="Pick to remind" class="h-4 w-4 shrink-0 cursor-pointer accent-[#D6202B]">
                <span aria-hidden="true" x-text="initials(row.name)" style="font-size:11.6px"
                      class="inline-flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-logo bg-primary-light font-semibold text-primary-dark"></span>
                <div class="min-w-0">
                  <span class="block truncate font-semibold text-ink" x-text="row.name"></span>
                  <span class="block truncate text-caption text-ink-muted" x-text="row.owner?.phone || \'No owner\'"></span>
                </div>
              </div>
            </td>
            <td class="px-lg py-md align-middle text-bodysm text-ink hidden md:table-cell">
              <span class="tabular-nums" x-text="row.gst_number || \'—\'"></span>
            </td>
            <td class="px-lg py-md align-middle text-bodysm">
              <span class="inline-flex items-center rounded-field px-md py-[5px] text-tag whitespace-nowrap"
                    :class="{
                      \'bg-primary-light text-primary-dark\': row.review_state === \'verified\',
                      \'bg-warning-bg text-warning\': row.review_state === \'pending\',
                      \'bg-surface-muted text-ink-secondary\': row.review_state === \'no_document\',
                    }"
                    x-text="{ verified: \'Verified\', pending: \'Awaiting review\', no_document: \'No document\' }[row.review_state]"></span>
              <template x-if="row.review_state === \'no_document\'">
                <span class="mt-[4px] flex flex-wrap items-center gap-x-sm">
                  <span x-show="row.document_reminded_at" class="text-caption text-ink-muted" x-text="\'Reminded \' + timeAgo(row.document_reminded_at)"></span>
                  <button type="button" x-show="canWrite" @click.stop="remindOrgs(false, [row.id])"
                          class="text-caption font-semibold text-primary-dark hover:underline">Remind</button>
                </span>
              </template>
            </td>
            <td class="px-lg py-md align-middle text-bodysm text-right tabular-nums">
              <span x-text="row.active_jobs"></span><span class="text-ink-muted" x-text="\' / \' + row.jobs"></span>
            </td>
            <td class="px-lg py-md align-middle text-right hidden lg:table-cell">
              <span class="text-caption text-ink-muted" x-text="timeAgo(row.created_at)"></span>
            </td>
          </tr>
        </template>',
    ])
  </div>
</template>

{{-- ── detail ────────────────────────────────────────────────────────── --}}
<template x-if="view === 'organisationDetail'">
  <div class="animate-enter-up">
    <template x-if="orgDetail.busy && !orgDetail.data">
      @include('admin.partials.loading-panel', ['label' => 'Loading the company…'])
    </template>

    <template x-if="orgDetail.data">
      <div>
        @include('admin.partials.back', ['to' => 'organisations', 'label' => 'Back to companies'])

        <div class="mb-lg flex flex-wrap items-end justify-between gap-md">
          <div class="flex min-w-0 items-center gap-lg">
            <span aria-hidden="true" x-text="initials(orgDetail.data.organisation.name)" style="font-size:17px"
                  class="inline-flex h-[50px] w-[50px] shrink-0 items-center justify-center rounded-logo bg-primary-light font-semibold text-primary-dark"></span>
            <div class="min-w-0">
              <span class="block text-kicker text-ink-secondary">COMPANY</span>
              <h1 class="mt-[2px] truncate text-h2 text-ink" x-text="orgDetail.data.organisation.name"></h1>
              <p class="mt-xs text-bodysm text-ink-secondary" x-show="orgDetail.data.organisation.gst_number" x-text="'GST ' + orgDetail.data.organisation.gst_number"></p>
            </div>
          </div>
          <span class="inline-flex items-center rounded-field px-md py-[5px] text-tag whitespace-nowrap"
                :class="orgDetail.data.organisation.verified ? 'bg-primary-light text-primary-dark' : 'bg-surface-muted text-ink-secondary'"
                x-text="orgDetail.data.organisation.verified ? 'Verified' : 'Unverified'"></span>
        </div>

        {{--
          What actually changes for candidates the moment the switch is
          flipped. Stating the number up front is the difference between
          approving a record and knowing you are publishing three jobs.
        --}}
        <template x-if="canWrite && !orgDetail.data.organisation.verified">
          <div class="mb-md flex flex-wrap items-center justify-between gap-md rounded-card border-hair border-primary-line bg-primary-light p-lg">
            <div class="min-w-0">
              <p class="text-bodysm font-semibold text-primary-dark">
                <template x-if="orgDetail.data.impact.currently_hidden">
                  <span><span x-text="orgDetail.data.impact.active_postings"></span> active posting(s) are hidden from candidates pending this decision.</span>
                </template>
                <template x-if="!orgDetail.data.impact.currently_hidden">
                  <span>This company is not verified.</span>
                </template>
              </p>
              <p class="mt-[2px] text-caption text-ink-secondary"
                 x-text="orgDetail.data.organisation.has_document
                   ? 'Verify after checking the business document. Its paid jobs go live automatically; other waiting jobs can then be approved below.'
                   : 'No business document yet — the employer uploads it after paying for a plan, or you can upload it below. It can be verified once the document is in.'"></p>
            </div>
            {{-- No document link here: the certificate has its own card below,
                 which is reachable whatever the verification state. --}}
            <div class="flex flex-wrap items-center gap-sm">
              <button @click="verifyOrg()" :disabled="!orgDetail.data.organisation.has_document"
                      :title="orgDetail.data.organisation.has_document ? '' : 'Waiting for the business document'"
                      class="disabled:cursor-not-allowed disabled:opacity-50 inline-flex h-[42px] items-center justify-center gap-sm rounded-button px-md text-btn font-semibold
                             bg-primary text-ink-onPrimary shadow-button transition-[background-color,transform] duration-micro ease-out
                             hover:bg-primary-dark active:scale-[0.97]">
                <span x-html="ICONS.badgeCheck" class="[&>svg]:h-[18px] [&>svg]:w-[18px]"></span>
                <span>Verify company</span>
              </button>
            </div>
          </div>
        </template>

        {{-- Withdrawing removes public trust from a live employer, so the
             reason is required: six months later it is the only thing that
             will explain why. --}}
        <template x-if="canWrite && orgDetail.data.organisation.verified">
          <div class="mb-md flex flex-col gap-sm rounded-card border-hair border-hairline bg-surface shadow-card p-lg sm:flex-row sm:items-center">
            <input x-model="orgUnverifyReason" placeholder="Reason for withdrawing verification (required)"
                   class="h-[46px] flex-1 rounded-field bg-surface-muted px-md text-input text-ink placeholder:text-ink-muted border-hair border-transparent outline-none transition-[border-color,box-shadow] duration-micro focus:border-focus focus:border-primary focus:shadow-glow">
            <button @click="unverifyOrg()" :disabled="orgUnverifyReason.trim().length < 3"
                    class="inline-flex h-[46px] shrink-0 items-center justify-center rounded-button px-md text-btn font-semibold
                           bg-surface text-danger border-btn border-danger transition-[background-color,transform] duration-micro ease-out
                           hover:bg-danger-bg active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50 disabled:border-hairline">
              Withdraw verification
            </button>
          </div>
        </template>

        <div class="grid grid-cols-1 gap-md lg:grid-cols-3">
          <div class="lg:col-span-2 space-y-md">
            {{--
              The GST certificate itself — the thing the whole screen exists to
              judge, so it is shown rather than linked to.

              Deliberately outside the verify/unverify banners: it used to live
              inside the "not verified" one, which meant an already-verified
              employer's document could not be reached at all, and the review
              history below had nothing to check against.

              The URL is a signed, ~15-minute link minted per request off the
              private disk. It must never be cached or persisted — by the time
              a stored copy were reused it would already have expired.

              `data?.` because these nested x-ifs re-evaluate before the outer
              one tears down when the page reloads its record (data -> null),
              which threw a TypeError after every verify/withdraw.
            --}}
            <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card">
              <div class="flex flex-wrap items-center justify-between gap-md border-b border-hairline-divider px-lg py-md">
                <div class="min-w-0">
                  <h2 class="text-h3 text-ink">Company document</h2>
                  <p class="mt-[2px] truncate text-caption text-ink-muted"
                     x-text="orgDetail.data.organisation.document_name || 'Company document'"></p>
                </div>
                {{-- The admin can add it for an employer who has not (sent
                     by email or WhatsApp) — or replace it. --}}
                <template x-if="canWrite">
                  <label class="inline-flex h-9 shrink-0 cursor-pointer items-center justify-center gap-sm rounded-button px-md text-btnghost font-semibold
                                bg-surface text-ink border-btn border-hairline transition-colors duration-micro hover:bg-surface-muted"
                         :class="orgDocUploading && 'pointer-events-none opacity-60'">
                    <span x-html="ICONS.fileText" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                    <span x-text="orgDocUploading ? 'Uploading…' : (orgDetail.data.organisation.document_url ? 'Replace document' : 'Upload document')"></span>
                    <input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/*" class="sr-only" @change="uploadOrgDocument($event)">
                  </label>
                </template>
                <template x-if="orgDetail.data?.organisation.document_url">
                  <a :href="orgDetail.data?.organisation.document_url" target="_blank" rel="noopener"
                     class="inline-flex h-9 shrink-0 items-center justify-center gap-sm rounded-button px-md text-btnghost font-semibold
                            bg-surface text-primary border-btn border-primary transition-colors duration-micro hover:bg-primary-light">
                    <span x-html="ICONS.fileText" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                    <span>Open full size</span>
                  </a>
                </template>
              </div>

              {{-- Nothing uploaded is a different conversation from a document
                   that fails review, so it gets its own state rather than an
                   empty frame. --}}
              <template x-if="!orgDetail.data?.organisation.document_url">
                @include('admin.partials.empty-state', [
                  'icon' => 'fileText', 'title' => 'No document on file',
                  'message' => 'This company has not uploaded a company document yet (GST certificate, shop licence or registration), so there is nothing to verify against. Ask them to upload one, or upload it here with “Upload document” if they sent it to you.',
                ])
              </template>

              <template x-if="orgDetail.data?.organisation.document_url && docKind(orgDetail.data.organisation) === 'image'">
                {{-- Checkered-neutral ground, since scans are usually white on
                     white and would otherwise dissolve into the card. --}}
                <div class="bg-canvas-alt p-lg">
                  <a :href="orgDetail.data?.organisation.document_url" target="_blank" rel="noopener" class="block">
                    <img :src="orgDetail.data?.organisation.document_url" alt="Company document"
                         class="mx-auto max-h-[520px] w-auto max-w-full rounded-field border-hair border-hairline bg-surface object-contain shadow-card">
                  </a>
                </div>
              </template>

              {{-- PDFs get an inline viewer rather than a forced download: most
                   certificates are one page and opening a tab per employer is
                   the slowest part of working this queue. --}}
              <template x-if="orgDetail.data?.organisation.document_url && docKind(orgDetail.data.organisation) === 'pdf'">
                <div class="bg-canvas-alt p-lg">
                  <object :data="orgDetail.data?.organisation.document_url" type="application/pdf"
                          class="h-[520px] w-full rounded-field border-hair border-hairline bg-surface">
                    <p class="p-lg text-bodysm text-ink-secondary">
                      This browser will not display the PDF inline — use “Open full size” above.
                    </p>
                  </object>
                </div>
              </template>

              <template x-if="orgDetail.data?.organisation.document_url && docKind(orgDetail.data.organisation) === 'other'">
                <div class="p-lg">
                  <p class="text-bodysm text-ink-secondary">
                    This file type cannot be previewed here — use “Open full size” to download it.
                  </p>
                </div>
              </template>
            </div>

            {{--
              The checks a human would run before granting the badge.
              Deliberately advisory: nothing here blocks the button. What it
              removes is the need to go hunting for each fact across four cards.
            --}}
            <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card p-lg">
              <div class="flex items-end gap-md mb-md"><h2 class="flex-1 text-h3 text-ink">Review checklist</h2></div>
              <ul class="space-y-md">
                <template x-for="check in orgDetail.data.review" :key="check.key">
                  <li class="flex items-start gap-md">
                    <span :class="checkClass(check.status)"
                          class="inline-flex shrink-0 items-center rounded-chip px-[7px] py-[2px] text-caption font-semibold uppercase"
                          x-text="check.status"></span>
                    <div class="min-w-0">
                      <p class="text-bodysm font-semibold text-ink" x-text="check.label"></p>
                      <p class="text-caption text-ink-secondary" x-text="check.detail"></p>
                    </div>
                  </li>
                </template>
              </ul>
            </div>

            <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card p-lg">
              <div class="flex items-end gap-md mb-md"><h2 class="flex-1 text-h3 text-ink">Profile</h2></div>
              <div class="grid gap-lg grid-cols-1 sm:grid-cols-2">
                @include('admin.partials.field', ['label' => 'Industry', 'value' => 'orgDetail.data.organisation.industry'])
                @include('admin.partials.field', ['label' => 'Size', 'value' => 'orgDetail.data.organisation.size'])
                @include('admin.partials.field', ['label' => 'Website', 'value' => 'orgDetail.data.organisation.website'])
                @include('admin.partials.field', ['label' => 'Address', 'value' => 'orgDetail.data.organisation.address'])
              </div>
              <template x-if="orgDetail.data.organisation.about">
                <div class="mt-lg">
                  <span class="block text-kicker text-ink-secondary">ABOUT</span>
                  <p class="mt-xs whitespace-pre-line text-bodysm text-ink" x-text="orgDetail.data.organisation.about"></p>
                </div>
              </template>
            </div>

            <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card flex flex-col">
              {{-- Every job of this company in one place. Approving is step 2:
                   the buttons appear once the company itself is verified. --}}
              <div class="flex flex-wrap items-center justify-between gap-sm border-b border-hairline-divider px-lg py-md">
                <h2 class="text-h4 text-ink">Jobs
                  <span class="font-normal text-ink-muted" x-text="'(' + orgDetail.data.jobs.length + ')'"></span>
                </h2>
                <div class="flex flex-wrap items-center gap-sm">
                  <template x-if="canWrite && orgDetail.data.organisation.verified && orgDetail.data.jobs_waiting > 0">
                    <button @click="approveAllCompanyJobs()"
                            class="inline-flex h-9 items-center justify-center gap-xs rounded-button px-md text-btnghost font-semibold
                                   bg-primary text-ink-onPrimary shadow-button transition-colors duration-micro hover:bg-primary-dark">
                      <span x-html="ICONS.check" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                      <span x-text="'Approve all waiting (' + orgDetail.data.jobs_waiting + ')'"></span>
                    </button>
                  </template>
                  <template x-if="orgDetail.data.jobs.length">
                    <button @click="viewCompanyJobs(orgDetail.data.organisation)"
                            class="text-bodysm font-semibold text-primary-dark hover:underline">Open in Job postings →</button>
                  </template>
                </div>
              </div>
              <template x-if="!orgDetail.data.organisation.verified && orgDetail.data.jobs_waiting > 0">
                <p class="border-b border-hairline-divider bg-warning-bg px-lg py-sm text-caption text-ink">
                  <span class="font-semibold" x-text="orgDetail.data.jobs_waiting + ' job(s)'"></span>
                  waiting. Verify the company first — then you can approve its jobs here.
                </p>
              </template>
              <template x-if="orgDetail.data.jobs.length === 0">
                <p class="p-lg text-bodysm text-ink-muted">This company has not posted a job yet.</p>
              </template>
              <ul class="max-h-[460px] overflow-y-auto thin-scrollbar">
                <template x-for="job in orgDetail.data.jobs" :key="job.id">
                  <li class="flex items-center gap-md border-b border-hairline-divider px-lg py-md last:border-0">
                    <button @click="openJob(job.id)" class="min-w-0 flex-1 text-left hover:text-primary-dark">
                      <span class="block truncate text-bodysm font-semibold text-ink" x-text="job.title"></span>
                      <span class="block truncate text-caption text-ink-muted"
                            x-text="job.code + ' · ' + job.city + ' · ' + job.applicants + ' applicant(s) · ' + timeAgo(job.posted_at)"></span>
                      <span class="mt-[2px] inline-flex items-center rounded-chip px-[7px] py-[1px] text-caption"
                            :class="stageTone(job.stage)" x-text="job.stage_label"></span>
                    </button>
                    <span class="hidden sm:inline" x-html="statusDot(job.status, 'job')"></span>
                    <template x-if="canWrite && job.awaiting_review && orgDetail.data.organisation.verified">
                      <button @click="approveCompanyJob(job.id)"
                              class="inline-flex h-9 shrink-0 items-center justify-center rounded-button px-md text-btnghost font-semibold
                                     bg-surface text-primary border-btn border-primary transition-colors duration-micro hover:bg-primary-light">
                        Approve
                      </button>
                    </template>
                  </li>
                </template>
              </ul>
            </div>
          </div>

          <div class="space-y-md">
            <template x-if="orgDetail.data.owner">
              <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card p-lg">
                <div class="flex items-end gap-md mb-md"><h2 class="flex-1 text-h3 text-ink">Account holder</h2></div>
                <button @click="openUser(orgDetail.data.owner.id)"
                        class="flex w-full items-center justify-between gap-md rounded-field p-sm -m-sm text-left transition-colors duration-micro hover:bg-canvas-alt">
                  <span class="text-bodysm text-ink" x-text="orgDetail.data.owner.phone"></span>
                  <span x-html="ICONS.chevronRight" class="[&>svg]:h-4 [&>svg]:w-4 text-ink-muted"></span>
                </button>
                {{-- Other employers under the same account — relevant context
                     when judging one of them. --}}
                <template x-if="orgDetail.data.owner.other_organisations.length">
                  <div class="mt-md border-t border-hairline-divider pt-md">
                    <span class="block text-kicker text-ink-secondary">ALSO RUNS</span>
                    <ul class="mt-sm space-y-xs">
                      <template x-for="other in orgDetail.data.owner.other_organisations" :key="other.id">
                        <li>
                          <button @click="openOrganisation(other.id)"
                                  class="flex w-full items-center justify-between gap-md text-left text-bodysm text-ink transition-colors hover:text-primary-dark">
                            <span class="truncate" x-text="other.name"></span>
                            <span class="shrink-0 text-caption" :class="other.verified ? 'text-success' : 'text-ink-muted'"
                                  x-text="other.verified ? 'verified' : 'unverified'"></span>
                          </button>
                        </li>
                      </template>
                    </ul>
                  </div>
                </template>
              </div>
            </template>

            {{-- The history a boolean cannot hold: re-uploading a GST document
                 resets `verified`, so an employer can pass through this queue
                 more than once and only the log says what happened each time. --}}
            <div class="rounded-card overflow-hidden bg-surface border-hair border-hairline shadow-card flex flex-col">
              <div class="border-b border-hairline-divider px-lg py-md"><h2 class="text-h4 text-ink">History</h2></div>
              <template x-if="orgDetail.data.audit.length === 0">
                <p class="p-lg text-bodysm text-ink-muted">No admin has acted on this company yet.</p>
              </template>
              <ul class="max-h-[320px] overflow-y-auto thin-scrollbar">
                <template x-for="(log, i) in orgDetail.data.audit" :key="i + log.at">
                  <li class="border-b border-hairline-divider px-lg py-md last:border-0">
                    <p class="text-bodysm text-ink" x-text="log.summary"></p>
                    <p class="mt-[2px] text-caption text-ink-muted"
                       x-text="log.admin_email + ' · ' + timeAgo(log.at)"></p>
                  </li>
                </template>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
