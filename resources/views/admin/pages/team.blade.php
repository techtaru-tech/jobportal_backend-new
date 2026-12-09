{{--
  Admin team & roles — who can sign in to this panel, and what each role may
  see and change. Reading needs `team.view`; every change needs
  `team.manage`. The server refuses an admin changing their own role,
  deactivating or deleting themselves, so those are not offered on the "You"
  row. Only Super admin is fixed; every other role is built (and can be
  edited or deleted) from the permission catalogue: per section a "see it"
  permission plus its named actions. Only a super admin can hand out or touch
  Super admin.
--}}
<template x-if="view === 'team'">
  <div class="animate-enter-up" x-init="loadTeam()">
    @include('admin.partials.page-header', [
      'kicker' => 'Admin team',
      'title' => 'Admin team & roles',
      'description' => 'Who can sign in to this panel, and what each role can see and change. A changed role, password or deactivation signs that admin out everywhere.',
    ])

    {{-- Tabs: the same segmented control as the dashboard's activity chart. --}}
    <div class="mb-lg flex flex-wrap items-center justify-between gap-md">
      <div role="tablist" class="inline-flex gap-[2px] rounded-chip bg-surface-muted p-[3px]">
        <template x-for="tab in [{ key: 'admins', label: 'Admins' }, { key: 'roles', label: 'Roles' }]" :key="tab.key">
          <button role="tab" :aria-selected="team.tab === tab.key" @click="team.tab = tab.key"
                  :class="team.tab === tab.key ? 'bg-canvas font-semibold text-primary-dark shadow-card' : 'bg-transparent text-ink-secondary hover:text-ink'"
                  class="shrink-0 whitespace-nowrap rounded-chip px-lg py-[7px] text-chip transition-[background-color,color,box-shadow] duration-micro">
            <span x-text="tab.label"></span>
            <span class="ml-[2px] tabular-nums text-ink-muted" x-text="'(' + (tab.key === 'admins' ? team.admins.length : team.roles.length) + ')'"></span>
          </button>
        </template>
      </div>
      <div class="flex items-center gap-sm" x-show="can('team.manage')">
        <button type="button" x-show="team.tab === 'admins'" @click="openAdminForm()" :disabled="!team.roles.length" class="wa-btn-sm">
          <span x-html="ICONS.plus" class="[&>svg]:h-4 [&>svg]:w-4"></span> Add admin
        </button>
        <button type="button" x-show="team.tab === 'roles'" @click="openRoleForm()" :disabled="!team.sections.length" class="wa-btn-sm">
          <span x-html="ICONS.plus" class="[&>svg]:h-4 [&>svg]:w-4"></span> Add role
        </button>
      </div>
    </div>

    <template x-if="team.busy && !team.admins.length">
      @include('admin.partials.loading-panel', ['label' => 'Loading the admin team…'])
    </template>

    <template x-if="team.error && !team.admins.length">
      <div class="rounded-card border-hair border-hairline bg-surface">
        @include('admin.partials.empty-state', [
          'tone' => 'error', 'icon' => 'alert', 'title' => 'Something went wrong',
          'message' => 'That did not load. Please try again.',
        ])
      </div>
    </template>

    {{-- ── Admins ─────────────────────────────────────────────────────── --}}
    <template x-if="team.tab === 'admins' && team.admins.length">
      <div :class="team.busy && 'pointer-events-none opacity-60 transition-opacity duration-component'"
           class="overflow-hidden rounded-card border-hair border-hairline bg-surface">
        <div class="thin-scrollbar overflow-x-auto">
          <table class="w-full border-collapse text-left">
            <thead class="sticky top-0 z-10 bg-surface">
              <tr>
                <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted">ADMIN</th>
                <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted">ROLE</th>
                <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted">STATUS</th>
                <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted hidden md:table-cell">LAST LOGIN</th>
                <th scope="col" class="whitespace-nowrap border-b border-hairline px-lg py-md text-kicker text-ink-muted text-right" x-show="can('team.manage')">ACTIONS</th>
              </tr>
            </thead>
            <tbody>
              <template x-for="row in team.admins" :key="row.id">
                <tr class="border-b border-hairline-divider last:border-0 transition-colors duration-micro hover:bg-canvas-alt"
                    :class="!row.is_active && 'bg-canvas-alt'">
                  <td class="px-lg py-md align-middle text-bodysm text-ink">
                    <div class="flex items-center gap-md">
                      <span aria-hidden="true" x-text="initials(row.name)" style="font-size:11.6px"
                            class="inline-flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-logo bg-primary-light font-semibold text-primary-dark"></span>
                      <div class="min-w-0">
                        <span class="flex items-center gap-xs">
                          <span class="truncate font-semibold text-ink" x-text="row.name"></span>
                          <span x-show="isSelf(row)" class="rounded-full bg-primary-light px-sm py-[1px] text-[11px] font-semibold text-primary-dark">You</span>
                        </span>
                        <span class="block truncate text-caption text-ink-muted" x-text="row.email"></span>
                      </div>
                    </div>
                  </td>
                  <td class="px-lg py-md align-middle text-bodysm">
                    <span class="inline-flex items-center rounded-field px-md py-[5px] text-tag whitespace-nowrap bg-surface-muted text-ink-secondary"
                          :title="(roleByKey(row.role) || {}).description || ''" x-text="row.role_name"></span>
                  </td>
                  <td class="px-lg py-md align-middle text-bodysm">
                    <span class="rounded-full px-sm py-[1px] text-[11px] font-semibold"
                          :class="row.is_active ? 'bg-success-bg text-success' : 'bg-surface-muted text-ink-muted'"
                          x-text="row.is_active ? 'Active' : 'Deactivated'"></span>
                  </td>
                  <td class="px-lg py-md align-middle hidden md:table-cell">
                    <span class="text-caption text-ink-muted" :title="row.last_login_at ? fmtDateTime(row.last_login_at) : ''"
                          x-text="row.last_login_at ? timeAgo(row.last_login_at) : 'Never'"></span>
                  </td>
                  <td class="px-lg py-md align-middle text-right" x-show="can('team.manage')">
                    <div class="inline-flex items-center justify-end gap-sm" x-show="canTouchAdmin(row)">
                      <button type="button" @click="openAdminForm(row)" class="wa-btn-ghost-sm">Edit</button>
                      <template x-if="!isSelf(row)">
                        <span class="inline-flex items-center gap-sm">
                          <button type="button" @click="toggleAdminActive(row)" :disabled="team.rowBusy === row.id" class="wa-btn-ghost-sm"
                                  :class="row.is_active && '!border-danger !text-danger hover:!bg-danger-bg'"
                                  x-text="row.is_active ? 'Deactivate' : 'Activate'"></button>
                          <button type="button" @click="deleteAdmin(row)" :disabled="team.rowBusy === row.id"
                                  title="Delete admin" aria-label="Delete admin"
                                  class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted transition-colors hover:bg-danger-bg hover:text-danger">
                            <span x-html="ICONS.trash" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                          </button>
                        </span>
                      </template>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    {{-- ── Roles ──────────────────────────────────────────────────────── --}}
    <template x-if="team.tab === 'roles' && team.roles.length">
      <div :class="team.busy && 'pointer-events-none opacity-60 transition-opacity duration-component'"
           class="grid gap-md lg:grid-cols-2">
        <template x-for="role in team.roles" :key="role.key">
          <section class="flex flex-col rounded-card bg-surface border-hair border-hairline shadow-card">
            <div class="flex items-start justify-between gap-md border-b border-hairline-divider px-lg py-md">
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-xs">
                  <span class="text-bodysm font-semibold text-ink" x-text="role.name"></span>
                  <span x-show="role.locked" title="Super admin always has every permission and cannot be changed"
                        class="inline-flex items-center gap-[3px] rounded-full bg-surface-muted px-sm py-[1px] text-[11px] font-semibold text-ink-secondary">
                    <span x-html="ICONS.lock" class="[&>svg]:h-3 [&>svg]:w-3"></span> Fixed
                  </span>
                </div>
                <p class="mt-[2px] text-caption text-ink-muted" x-text="role.description || 'No description.'"></p>
              </div>
              <span class="shrink-0 text-caption tabular-nums text-ink-secondary"
                    x-text="role.admins + (role.admins === 1 ? ' admin' : ' admins')"></span>
            </div>
            <p class="flex-1 px-lg py-md text-caption text-ink-secondary" x-text="roleSummary(role)"></p>
            <div class="flex flex-wrap items-center justify-end gap-sm border-t border-hairline-divider px-lg py-sm">
              <template x-if="role.locked || !can('team.manage')">
                <button type="button" @click="openRoleForm(role, true)" class="wa-btn-ghost-sm">
                  <span x-html="ICONS.eye" class="[&>svg]:h-4 [&>svg]:w-4"></span> View permissions
                </button>
              </template>
              <template x-if="!role.locked && can('team.manage')">
                <span class="inline-flex items-center gap-sm">
                  <button type="button" @click="openRoleForm(role)" class="wa-btn-ghost-sm">Edit</button>
                  {{-- A span carries the tooltip: a disabled button fires no hover events. --}}
                  <span :title="role.admins > 0 ? role.admins + ' admin(s) still have this role. Give them another role first.' : 'Delete role'">
                    <button type="button" @click="deleteRole(role)" :disabled="role.admins > 0 || team.rowBusy === 'role-' + role.id"
                            aria-label="Delete role"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted transition-colors hover:bg-danger-bg hover:text-danger disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-ink-muted">
                      <span x-html="ICONS.trash" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                    </button>
                  </span>
                </span>
              </template>
            </div>
          </section>
        </template>
      </div>
    </template>

    {{-- ── Add / edit an admin ───────────────────────────────────────── --}}
    <template x-if="adminForm">
      <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-md sm:items-center"
           @keydown.escape.window="adminForm = null" @click.self="adminForm = null">
        <div class="w-full max-w-[520px] rounded-card bg-surface shadow-card" role="dialog" aria-modal="true">
          <div class="flex items-center justify-between border-b border-hairline-divider px-lg py-md">
            <div>
              <span class="block text-kicker text-ink-secondary">ADMIN TEAM</span>
              <h2 class="text-h3 text-ink" x-text="adminForm.id ? 'Edit admin' : 'Add an admin'"></h2>
            </div>
            <button type="button" @click="adminForm = null" aria-label="Close"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted hover:bg-surface-muted">
              <span x-html="ICONS.x" class="[&>svg]:h-5 [&>svg]:w-5"></span>
            </button>
          </div>

          <form class="space-y-md px-lg py-lg" @submit.prevent="saveAdmin()" novalidate>
            <label class="block">
              <span class="block text-caption text-ink-muted">Name</span>
              <input type="text" maxlength="100" x-model="adminForm.name" autocomplete="off"
                     :class="fieldError(adminForm, 'name') && '!border-danger'"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
              <span x-show="fieldError(adminForm, 'name')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(adminForm, 'name')"></span>
            </label>
            <label class="block">
              <span class="block text-caption text-ink-muted">Email (used to sign in)</span>
              <input type="email" maxlength="150" x-model="adminForm.email" autocomplete="off"
                     :class="fieldError(adminForm, 'email') && '!border-danger'"
                     class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
              <span x-show="fieldError(adminForm, 'email')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(adminForm, 'email')"></span>
            </label>
            <div>
              <span class="block text-caption text-ink-muted"
                    x-text="adminForm.id ? 'New password (leave blank to keep the current one)' : 'Password'"></span>
              <div class="mt-xs flex items-center gap-sm">
                <div class="relative flex-1">
                  <input :type="adminForm.show ? 'text' : 'password'" x-model="adminForm.password" autocomplete="new-password"
                         :class="fieldError(adminForm, 'password') && '!border-danger'"
                         class="h-[42px] w-full rounded-field bg-surface-muted pl-md pr-[44px] text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                  <button type="button" @click="adminForm.show = !adminForm.show"
                          :aria-label="adminForm.show ? 'Hide password' : 'Show password'" :title="adminForm.show ? 'Hide password' : 'Show password'"
                          class="absolute right-[6px] top-1/2 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-button text-ink-muted hover:bg-hairline hover:text-ink">
                    <span x-html="ICONS.eye" class="[&>svg]:h-4 [&>svg]:w-4"></span>
                  </button>
                </div>
                <button type="button" @click="generatePasswordInto(adminForm)" class="wa-btn-ghost-sm shrink-0">
                  <span x-html="ICONS.sparkles" class="[&>svg]:h-4 [&>svg]:w-4"></span> Generate
                </button>
              </div>
              <span x-show="fieldError(adminForm, 'password')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(adminForm, 'password')"></span>
              <span x-show="!fieldError(adminForm, 'password')" class="mt-[3px] block text-caption text-ink-muted">At least 8 characters, with letters and numbers. Share it with them privately.</span>
            </div>

            <div>
              <span class="block text-caption text-ink-muted">Role</span>
              <template x-if="adminForm.self">
                <p class="mt-xs rounded-field bg-canvas-alt px-md py-sm text-bodysm text-ink-secondary">
                  <span class="font-semibold text-ink" x-text="(roleByKey(adminForm.role) || {}).name || adminForm.role"></span>
                  — you cannot change your own role.
                </p>
              </template>
              <template x-if="!adminForm.self">
                <div class="mt-xs space-y-xs">
                  <template x-for="role in assignableRoles()" :key="role.key">
                    <label class="flex cursor-pointer items-start gap-sm rounded-field border-hair px-md py-sm transition-colors"
                           :class="adminForm.role === role.key ? 'border-primary bg-primary-light' : 'border-hairline hover:bg-surface-muted'">
                      <input type="radio" name="admin-role" :value="role.key" x-model="adminForm.role" class="mt-[3px] h-4 w-4 accent-[#D6202B]">
                      <span class="min-w-0">
                        <span class="block text-bodysm font-semibold text-ink" x-text="role.name"></span>
                        <span class="block text-caption text-ink-muted" x-text="role.description || roleSummary(role)"></span>
                      </span>
                    </label>
                  </template>
                </div>
              </template>
              <span x-show="fieldError(adminForm, 'role')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(adminForm, 'role')"></span>
            </div>

            {{-- Server refusals not tied to a field above ("only a super admin…",
                 "you can only give permissions you have yourself…"). --}}
            <template x-for="msg in otherErrors(adminForm, ['name', 'email', 'password', 'role'])" :key="msg">
              <p class="rounded-field bg-danger-bg px-md py-sm text-caption text-danger" x-text="msg"></p>
            </template>

            <div class="flex justify-end gap-sm pt-xs">
              <button type="button" @click="adminForm = null" class="wa-btn-ghost-sm">Cancel</button>
              <button type="submit" :disabled="adminForm.saving" class="wa-btn-sm"
                      x-text="adminForm.saving ? 'Saving…' : (adminForm.id ? 'Save admin' : 'Add admin')"></button>
            </div>
          </form>
        </div>
      </div>
    </template>

    {{-- ── Add / edit / view a role ──────────────────────────────────── --}}
    <template x-if="roleForm">
      {{-- Taller than most screens: `my-auto` centres it when it fits and
           lets it scroll from the top when it does not (items-center would
           push the top out of reach). --}}
      <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-md"
           @keydown.escape.window="roleForm = null" @click.self="roleForm = null">
        <div class="my-auto w-full max-w-[680px] rounded-card bg-surface shadow-card" role="dialog" aria-modal="true">
          <div class="flex items-center justify-between border-b border-hairline-divider px-lg py-md">
            <div>
              <span class="block text-kicker text-ink-secondary" x-text="roleForm.locked ? 'FIXED ROLE' : 'ROLE'"></span>
              <h2 class="text-h3 text-ink" x-text="roleForm.readOnly ? roleForm.name : (roleForm.id ? 'Edit role' : 'Add a role')"></h2>
            </div>
            <button type="button" @click="roleForm = null" aria-label="Close"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-button text-ink-muted hover:bg-surface-muted">
              <span x-html="ICONS.x" class="[&>svg]:h-5 [&>svg]:w-5"></span>
            </button>
          </div>

          <form class="space-y-md px-lg py-lg" @submit.prevent="saveRole()" novalidate>
            <template x-if="!roleForm.readOnly">
              <div class="space-y-md">
                <label class="block">
                  <span class="block text-caption text-ink-muted">Role name</span>
                  <input type="text" maxlength="80" x-model="roleForm.name" placeholder="e.g. Night-shift moderator"
                         :class="fieldError(roleForm, 'name') && '!border-danger'"
                         class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                  <span x-show="fieldError(roleForm, 'name')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(roleForm, 'name')"></span>
                </label>
                <label class="block">
                  <span class="block text-caption text-ink-muted">Description (optional)</span>
                  <input type="text" maxlength="255" x-model="roleForm.description" placeholder="What this role is for"
                         :class="fieldError(roleForm, 'description') && '!border-danger'"
                         class="mt-xs h-[42px] w-full rounded-field bg-surface-muted px-md text-input text-ink border-hair border-hairline outline-none focus:border-primary">
                  <span x-show="fieldError(roleForm, 'description')" class="mt-[3px] block text-caption text-danger" x-text="fieldError(roleForm, 'description')"></span>
                </label>
              </div>
            </template>
            <template x-if="roleForm.readOnly">
              <p class="rounded-field bg-canvas-alt px-md py-sm text-caption text-ink-secondary"
                 x-text="(roleForm.description ? roleForm.description + ' ' : '') + (roleForm.locked ? 'This role always has every permission and cannot be changed.' : '')"></p>
            </template>

            {{-- Permissions, one block per section: "see it" plus its actions. --}}
            <div>
              <div class="mb-sm flex flex-wrap items-center justify-between gap-sm">
                <span class="block text-caption text-ink-muted">Permissions</span>
                <div x-show="!roleForm.readOnly" class="flex items-center gap-sm">
                  <button type="button" @click="setAllRolePerms(true)" class="text-caption font-semibold text-primary-dark hover:underline">Select all</button>
                  <span aria-hidden="true" class="text-caption text-ink-muted">·</span>
                  <button type="button" @click="setAllRolePerms(false)" class="text-caption font-semibold text-primary-dark hover:underline">Clear</button>
                </div>
              </div>
              <div class="overflow-hidden rounded-card border-hair border-hairline">
                <template x-for="section in team.sections" :key="section.key">
                  <div class="border-b border-hairline-divider px-md py-sm last:border-0"
                       :class="roleForm.checked[section.key + '.view'] ? 'bg-surface' : 'bg-canvas-alt'">
                    <div class="flex items-center justify-between gap-md">
                      <span class="text-bodysm font-semibold text-ink" x-text="section.label"></span>
                      <label x-show="!roleForm.readOnly && (section.actions || []).length" class="inline-flex shrink-0 cursor-pointer items-center gap-xs text-caption text-ink-secondary">
                        <input type="checkbox" :checked="sectionAllOn(section)" :data-section-all="section.key" @change="setSectionAll(section, $event.target.checked)"
                               :aria-label="'Everything in ' + section.label" class="h-4 w-4 accent-[#D6202B]">
                        All
                      </label>
                    </div>
                    <div class="mt-xs space-y-[6px]">
                      <label class="flex items-start gap-sm" :class="!roleForm.readOnly && 'cursor-pointer'">
                        <input type="checkbox" :disabled="roleForm.readOnly" :data-perm="section.key + '.view'"
                               :checked="roleForm.checked[section.key + '.view']"
                               @change="setRolePerm(section, section.key + '.view', $event.target.checked)"
                               class="mt-[3px] h-4 w-4 shrink-0 accent-[#D6202B] disabled:opacity-70">
                        <span class="min-w-0">
                          <span class="block text-bodysm text-ink">Can see this section</span>
                          <span class="block text-caption text-ink-muted" x-text="section.view"></span>
                        </span>
                      </label>
                      <template x-for="action in (section.actions || [])" :key="action.key">
                        <label class="flex items-start gap-sm pl-lg" :class="!roleForm.readOnly && 'cursor-pointer'">
                          <input type="checkbox" :disabled="roleForm.readOnly" :data-perm="action.key"
                                 :checked="roleForm.checked[action.key]"
                                 @change="setRolePerm(section, action.key, $event.target.checked)"
                                 class="mt-[3px] h-4 w-4 shrink-0 accent-[#D6202B] disabled:opacity-70">
                          <span class="block text-bodysm text-ink" x-text="action.label"></span>
                        </label>
                      </template>
                    </div>
                  </div>
                </template>
              </div>
            </div>
            <template x-for="msg in otherErrors(roleForm, ['name', 'description'])" :key="msg">
              <p class="rounded-field bg-danger-bg px-md py-sm text-caption text-danger" x-text="msg"></p>
            </template>
            <p x-show="!roleForm.readOnly" class="text-caption text-ink-muted">Ticking an action also lets the role see its section. Admins with this role get the change at once.</p>

            <div class="flex justify-end gap-sm pt-xs">
              <button type="button" @click="roleForm = null" class="wa-btn-ghost-sm" x-text="roleForm.readOnly ? 'Close' : 'Cancel'"></button>
              <button type="submit" x-show="!roleForm.readOnly" :disabled="roleForm.saving" class="wa-btn-sm"
                      x-text="roleForm.saving ? 'Saving…' : (roleForm.id ? 'Save role' : 'Add role')"></button>
            </div>
          </form>
        </div>
      </div>
    </template>
  </div>
</template>
