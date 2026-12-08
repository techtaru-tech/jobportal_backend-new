{{-- The signed-in admin's own password (account menu ▸ Change password). --}}
<template x-if="pwForm">
  <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-md sm:items-center"
       @keydown.escape.window="pwForm = null" @click.self="pwForm = null">
    <div class="w-full max-w-[460px] rounded-card bg-surface shadow-card" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between border-b border-hairline-divider px-lg py-md">
        <div>
          <span class="block text-kicker text-ink-secondary">YOUR ACCOUNT</span>
          <h2 class="text-h3 text-ink">Change password</h2>
        </div>
        <button type="button" @click="pwForm = null" aria-label="Close"
                class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted hover:bg-surface-muted">
          <span x-html="ICONS.x" class="[&>svg]:h-5 [&>svg]:w-5"></span>
        </button>
      </div>

      <form class="space-y-md px-lg py-lg" @submit.prevent="savePassword()" novalidate>
        <label class="block">
          <span class="block text-caption text-ink-muted">Current password</span>
          <input :type="pwForm.show ? 'text' : 'password'" x-model="pwForm.current_password" autocomplete="current-password"
                 :class="fieldError(pwForm, 'current_password') && '!border-danger'"
                 class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
          <span x-show="fieldError(pwForm, 'current_password')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(pwForm, 'current_password')"></span>
        </label>
        <div>
          <span class="block text-caption text-ink-muted">New password</span>
          <div class="mt-xs flex items-center gap-sm">
            <input :type="pwForm.show ? 'text' : 'password'" x-model="pwForm.password" autocomplete="new-password"
                   :class="fieldError(pwForm, 'password') && '!border-danger'"
                   class="h-[42px] min-w-0 flex-1 rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
            <button type="button" @click="generatePasswordInto(pwForm, 'password_confirmation')" class="wa-btn-ghost-sm shrink-0">
              <span x-html="ICONS.sparkles" class="[&>svg]:h-4 [&>svg]:w-4"></span> Generate
            </button>
          </div>
          <span x-show="fieldError(pwForm, 'password')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(pwForm, 'password')"></span>
          <span x-show="!fieldError(pwForm, 'password')" class="mt-[3px] block text-caption text-ink-muted">At least 8 characters, with letters and numbers.</span>
        </div>
        <label class="block">
          <span class="block text-caption text-ink-muted">Confirm new password</span>
          <input :type="pwForm.show ? 'text' : 'password'" x-model="pwForm.password_confirmation" autocomplete="new-password"
                 :class="fieldError(pwForm, 'password_confirmation') && '!border-danger'"
                 class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
          <span x-show="fieldError(pwForm, 'password_confirmation')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(pwForm, 'password_confirmation')"></span>
        </label>
        <label class="flex items-center gap-sm text-bodysm text-ink">
          <input type="checkbox" x-model="pwForm.show" class="h-4 w-4 accent-[#D6202B]"> Show passwords
        </label>
        <p class="rounded-field bg-canvas-alt px-md py-sm text-caption text-ink-secondary">You stay signed in here; every other device is signed out.</p>

        <div class="flex justify-end gap-sm pt-xs">
          <button type="button" @click="pwForm = null" class="wa-btn-ghost-sm">Cancel</button>
          <button type="submit" :disabled="pwForm.saving" class="wa-btn-sm" x-text="pwForm.saving ? 'Saving…' : 'Change password'"></button>
        </div>
      </form>
    </div>
  </div>
</template>
