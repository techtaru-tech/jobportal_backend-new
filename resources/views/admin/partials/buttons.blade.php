{{-- The small button classes the admin pages share with the website's
     signed-in pages (site/partials/components.blade.php), which the admin
     layout does not load. Tailwind's play build reads `text/tailwindcss`. --}}
<style type="text/tailwindcss">
@layer components {
  .wa-btn-sm { @apply inline-flex h-9 items-center justify-center gap-sm rounded-button bg-primary px-md text-btnghost font-semibold text-ink-onPrimary shadow-button transition-colors duration-micro hover:bg-primary-dark disabled:cursor-not-allowed disabled:bg-hairline disabled:text-ink-muted disabled:shadow-none; }
  .wa-btn-ghost-sm { @apply inline-flex h-9 items-center justify-center gap-sm rounded-button border-btn border-hairline bg-surface px-md text-btnghost font-semibold text-ink transition-colors duration-micro hover:border-hairline-strong hover:bg-surface-muted disabled:cursor-not-allowed disabled:text-ink-muted disabled:opacity-60; }
}
</style>
