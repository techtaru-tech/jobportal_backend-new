/**
 * Inthes Admin Panel — the Alpine component behind resources/views/admin/.
 *
 * A Blade + Alpine port of admin_panel/ (React + Vite), talking to the same
 * /api/v1/admin/* endpoints on the same origin, so there is no CORS setup and
 * no second build pipeline.
 *
 * Structure mirrors the React app it replaces:
 *   NAV / ICONS / QUICK_ACTIONS  -> components/layout/nav.ts
 *   the format* helpers          -> lib/format.ts
 *   STATUS_* maps                -> lib/chartTheme.ts + components/ui/Badge.tsx
 *   areaChart/statusPie/...      -> the Recharts components in pages/Dashboard
 *
 * The chart helpers own their scales so the Blade markup stays declarative:
 * every one returns plain geometry (percentages and point lists) that a
 * template can bind straight to an SVG attribute.
 */
(function () {
  const API_BASE = '/api/v1'

  /** Remembered across reloads: an operator who collapsed the rail meant it. */
  const COLLAPSE_KEY = 'inthes.admin.sidebarCollapsed'
  const TOKEN_KEY = 'inthes.admin.token'
  const ADMIN_KEY = 'inthes.admin.profile'

  /**
   * The panel's sections. The sidebar renders them as links and the top bar's
   * search matches against them, so a section added here shows up in both.
   *
   * `badge: true` puts the notification feed's open-work count beside the
   * item, surfacing work waiting to be done rather than only listing places to
   * go — the verification queue in particular is invisible otherwise.
   */
  /** The views that show the Accounts list, and the side each one picks. */
  const ACCOUNT_VIEWS = { users: '', employers: 'recruiter', jobSeekers: 'candidate' }

  const NAV = [
    { key: 'dashboard', section: 'dashboard', label: 'Dashboard', icon: 'dashboard',
      keywords: ['overview', 'home', 'stats', 'metrics', 'funnel', 'analytics'] },
    { key: 'users', section: 'users', label: 'All users', icon: 'users',
      keywords: ['users', 'candidates', 'recruiters', 'people', 'profiles'] },
    // The Accounts list with one side picked — the client's "Employer list"
    // and "Job seeker list", each with the state / city filters.
    { key: 'employers', section: 'users', label: 'Employers', icon: 'building',
      keywords: ['employers', 'recruiters', 'hospitals', 'employer list', 'downloads'] },
    { key: 'jobSeekers', section: 'users', label: 'Job seekers', icon: 'user',
      keywords: ['job seekers', 'candidates', 'employees', 'candidate list', 'downloads'] },
    { key: 'jobs', section: 'jobs', label: 'Posted jobs', icon: 'briefcase',
      keywords: ['jobs', 'vacancies', 'listings', 'postings'] },
    { key: 'applications', section: 'applications', label: 'Job applications', icon: 'clipboard',
      keywords: ['applicants', 'pipeline', 'shortlist', 'applied'] },
    { key: 'organisations', section: 'organisations', label: 'Companies & documents', icon: 'badgeCheck', badge: 'pending_verification',
      keywords: ['organisations', 'employers', 'companies', 'hospitals', 'verification', 'verify',
                 'gst', 'business document'] },
    { key: 'notifications', section: 'activity', label: 'Activity & alerts', icon: 'bell', badge: true,
      keywords: ['alerts', 'notifications', 'registered', 'signups', 'new employer',
                 'new job', 'approval', 'push', 'delivery', 'read rate'] },
    { key: 'pricing', section: 'billing', label: 'Plans & pricing', icon: 'creditCard',
      keywords: ['plans', 'pricing', 'price', 'job plans', 'posting price', 'free job post',
                 'free application', '1999', 'monthly', 'pro', 'resume price', 'gst'] },
    { key: 'priceZones', section: 'billing', label: 'District prices', icon: 'map',
      keywords: ['district', 'city price', 'zone', 'metro', 'location price', 'state price', 'pincode', 'mismatch'] },
    { key: 'subscriptions', section: 'billing', label: 'Plan subscribers', icon: 'creditCard',
      keywords: ['subscriptions', 'billing', 'subscribers', 'paid', 'free'] },
    { key: 'payments', section: 'billing', label: 'Payments & refunds', icon: 'wallet',
      keywords: ['payments', 'razorpay', 'gateway', 'keys', 'api key', 'webhook', 'orders',
                 'transactions', 'refunds', 'revenue', 'upi', 'card'] },
    { key: 'optionLists', section: 'catalog', label: 'Dropdown options', icon: 'sliders',
      keywords: ['skills', 'cities', 'qualifications', 'categories', 'options', 'lists',
                 'shifts', 'job types'] },
    { key: 'jobFilters', section: 'catalog', label: 'Job search filters', icon: 'funnel',
      keywords: ['filters', 'filter sheet', 'browse', 'search', 'refine', 'facets',
                 'salary filter', 'city filter'] },
    { key: 'content', section: 'content', label: 'Help & legal pages', icon: 'fileText',
      keywords: ['terms', 'privacy', 'about us', 'contact us', 'faq', 'faqs', 'help',
                 'support', 'legal', 'policy'] },
    { key: 'team', section: 'team', label: 'Admin team & roles', icon: 'shieldCheck',
      keywords: ['team', 'admins', 'roles', 'permissions', 'staff', 'password', 'access'] },
  ]

  /** Which list a detail view belongs to, for the breadcrumb and Back links. */
  const DETAIL_PARENT = {
    userDetail: 'users',
    jobDetail: 'jobs',
    applicationDetail: 'applications',
    organisationDetail: 'organisations',
    optionListDetail: 'optionLists',
  }

  /**
   * Which loader re-opens a detail view from the URL. The view lives in the
   * hash (`#/jobs`, `#/jobDetail/j_12`) so a reload, a shared link or the
   * browser's Back button lands where the operator was rather than on the
   * dashboard.
   */
  const DETAIL_OPENERS = {
    userDetail: 'openUser',
    jobDetail: 'openJob',
    applicationDetail: 'openApplication',
    organisationDetail: 'openOrganisation',
    optionListDetail: 'openOptionList',
  }

  /**
   * The permission section (App\Support\AdminPermissions::SECTIONS) a view
   * belongs to. A detail view belongs to its list's section. Null for a view
   * the panel does not know.
   */
  function sectionOf(view) {
    const item = NAV.find((n) => n.key === (DETAIL_PARENT[view] || view))
    return item ? item.section : null
  }

  /**
   * A strong random password for a new admin: 16 characters from an alphabet
   * without look-alikes (0/O, 1/l/I), always with a letter, a digit and a
   * symbol so it passes the server's "letters and numbers" rule.
   */
  function generatePassword(length = 16) {
    const lower = 'abcdefghijkmnpqrstuvwxyz'
    const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ'
    const digits = '23456789'
    const symbols = '!@#$%^&*-_=+?'
    const all = lower + upper + digits + symbols
    const rand = (n) => {
      const buf = new Uint32Array(1)
      crypto.getRandomValues(buf)
      return buf[0] % n
    }
    const pick = (set) => set[rand(set.length)]
    const chars = [pick(lower), pick(upper), pick(digits), pick(symbols)]
    while (chars.length < length) chars.push(pick(all))
    for (let i = chars.length - 1; i > 0; i--) {
      const j = rand(i + 1)
      ;[chars[i], chars[j]] = [chars[j], chars[i]]
    }
    return chars.join('')
  }

  const ACTIVITY_TABS = [
    { key: 'applications', label: 'Applications' },
    { key: 'users', label: 'New users' },
    { key: 'jobs', label: 'Postings' },
    { key: 'messages', label: 'Messages' },
  ]

  const JOB_STATUSES = ['pending_approval', 'active', 'paused', 'draft', 'closed', 'expired', 'rejected']
  const APP_STATUSES = ['applied', 'shortlisted', 'selected', 'rejected']

  /**
   * Status colours. Semantic, not decorative — the same status must be the
   * same colour on a dot as it is in the donut, or the chart and the table
   * beside it disagree about what "shortlisted" looks like.
   */
  const APPLICATION_DOTS = {
    applied: '#2563A6', shortlisted: '#EB0401', selected: '#1E9E5A', rejected: '#C81E1E',
  }
  const JOB_DOTS = {
    pending_approval: '#B8790A', active: '#1E9E5A', paused: '#B8790A', draft: '#9A9A9E',
    closed: '#6B6B70', expired: '#C81E1E', rejected: '#C81E1E',
  }
  /** Statuses whose raw value does not read as a label. */
  const APPLICATION_LABELS = {
    applied: 'Applied', shortlisted: 'Shortlisted',
    // The product's own wording — never "Rejected" where a person can read it.
    rejected: 'Not selected', selected: 'Selected',
  }
  const JOB_LABELS = { pending_approval: 'Pending approval' }

  /**
   * Short words for a role's actions on the Roles cards ("Posted jobs: see,
   * approve or reject"). An action missing here falls back to its catalogue
   * label, so a new server-side action still reads sensibly.
   */
  const ROLE_ACTION_WORDS = {
    'users.signout': 'sign out of all devices',
    'jobs.approve': 'approve or reject',
    'jobs.edit': 'pause, close and change expiry',
    'applications.status': 'change status',
    'organisations.verify': 'verify and approve waiting jobs',
    'organisations.documents': 'upload documents and send reminders',
    'billing.plans': 'change plans and prices',
    'billing.refund': 'refund and test the gateway',
    'catalog.manage': 'add, edit and reorder',
    'content.manage': 'edit',
    'team.manage': 'add admins and roles',
  }
  const lcFirst = (s) => (s ? s.charAt(0).toLowerCase() + s.slice(1) : '')

  // ── formatting ────────────────────────────────────────────────────────
  // Kept together so a date or a count never renders two different ways on
  // two screens. Mirrors admin_panel/src/lib/format.ts.

  const fmtNumber = (v) => (v ?? 0).toLocaleString('en-IN')
  // List state that is not a filter: search, results, sorting, selection.
  const FILTER_IGNORED = ['q', 'data', 'meta', 'busy', 'error', 'open', 'orgName', 'stage', 'sort', 'summary', 'picked']

  function fmtDate(iso) {
    if (!iso) return '—'
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return '—'
    return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' })
  }

  function fmtDateTime(iso) {
    if (!iso) return '—'
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return '—'
    return d.toLocaleString('en-IN', {
      day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit',
    })
  }

  /**
   * Relative time, mirroring the app's `Helpers.timeAgo`. Falls back to an
   * absolute date past a month: "7 weeks ago" is harder to place than
   * "2 Jul 2026", and precision stops being the useful thing at that range.
   */
  function timeAgo(iso) {
    if (!iso) return '—'
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return '—'

    const seconds = Math.floor((Date.now() - d.getTime()) / 1000)
    if (seconds < 60) return 'just now'
    const minutes = Math.floor(seconds / 60)
    if (minutes < 60) return `${minutes}m ago`
    const hours = Math.floor(minutes / 60)
    if (hours < 24) return `${hours}h ago`
    const days = Math.floor(hours / 24)
    if (days === 1) return 'yesterday'
    if (days < 30) return `${days}d ago`
    return fmtDate(iso)
  }

  /** Shortens a chart's day bucket to "19 Aug". */
  function shortDay(isoDate) {
    const d = new Date(`${isoDate}T00:00:00`)
    if (Number.isNaN(d.getTime())) return isoDate
    return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })
  }

  /**
   * Initials from a display name, matching `Helpers.initials` in the app:
   * first letters of the first two words, uppercased.
   */
  /** Words without a letter are skipped, so a phone number never reads as "81". */
  function initials(name) {
    const parts = String(name ?? '').trim().split(/\s+/).filter((w) => /\p{L}/u.test(w)).map((w) => w.replace(/[^\p{L}]/gu, ''))
    if (parts.length === 0) return ''
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
    return (parts[0][0] + parts[1][0]).toUpperCase()
  }

  /** A "nice" axis maximum, so ticks land on round numbers rather than 37. */
  function niceMax(value) {
    if (value <= 0) return 4
    const magnitude = Math.pow(10, Math.floor(Math.log10(value)))
    const normalized = value / magnitude
    const step = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10
    return step * magnitude
  }

  function adminApp() {
    return {
      // ── auth / shell ────────────────────────────────────────────────
      token: '',
      admin: null,
      isRestoring: true,
      loginForm: { email: '', password: '' },
      loginBusy: false,
      loginError: '',

      toast: '',
      toastError: false,
      _toastTimer: null,

      view: 'dashboard',
      drawerOpen: false,
      collapsed: false,

      bellOpen: false,
      profileOpen: false,
      searchOpen: false,
      searchQuery: '',
      searchHighlight: 0,

      NAV, ICONS: window.ICONS || {}, ACTIVITY_TABS,
      JOB_STATUSES, APP_STATUSES,

      QUICK_ACTIONS: [
        { label: 'Verify companies', hint: 'Review company documents', icon: 'badgeCheck',
          view: 'organisations', filter: { state: 'pending' } },
        { label: 'Unstick applications', hint: 'No movement in a while', icon: 'clipboard',
          view: 'applications', filter: { stuck: true } },
        { label: 'Review the queue', hint: 'Everything waiting on an operator', icon: 'bell',
          view: 'notifications' },
        { label: 'Reference data', hint: 'Skills, cities, qualifications', icon: 'sliders',
          view: 'optionLists' },
      ],

      // ── page state ──────────────────────────────────────────────────
      dash: { days: 30, data: null, busy: false, error: false, tab: 'applications' },
      notifications: { data: [], meta: null, delivery: null, windowDays: 0, busy: false },
      actionTotal: 0,
      /** Per-queue open counts from the feed, keyed as the NAV badges name them. */
      openWork: {},

      users: { q: '', role: '', onApp: '', verified: '', sort: '', region: '', city: '', from: '', to: '', data: [], meta: null, busy: false, error: false },
      userDetail: { data: null, busy: false },

      // `org` / `orgName`: set when the list is opened from a company page,
      // to show only that company's jobs.
      jobs: { q: '', status: '', stage: '', zero: false, unverified: false, missingCoords: false,
              org: '', orgName: '', plan: '', region: '', city: '', from: '', to: '',
              data: [], meta: null, busy: false, error: false },
      jobDetail: { data: null, busy: false },
      /** Paid-posting pipeline counts, for the stage pills above the list. */
      jobStages: [],
      /** Post a Job ▸ Choose plan — the price grid an operator edits. */
      // Plans & pricing: every price, free limit and duration (PlanSettings).
      pricing: { form: null, plans: { recruiter: [], jobSeeker: [] }, preview: null, busy: false, saving: false,
                 edit: null, editSaving: false, rowBusy: null },
      // District prices (PlanPricing): zones, which state / district is in which, and the Location check list.
      zones: { data: null, busy: false, saving: false, dirty: false, draft: null, q: '', open: {},
               check: { state: '', district: '', busy: false, result: null },
               locs: { status: 'attention', q: '', rows: [], meta: null, counts: null, busy: false, fix: null } },
      planSides: [
        { key: 'recruiter', title: 'EMPLOYER PLANS', hint: 'Bought to post jobs after the free job posts.' },
        { key: 'jobSeeker', title: 'JOB SEEKER PLANS', hint: 'Bought to apply after the free applications.' },
      ],
      jobStatusPick: '',
      jobExpiryPick: '',

      apps: { q: '', status: '', stuck: false, missingInterview: false, region: '', city: '', from: '', to: '',
              data: [], meta: null, busy: false, error: false },
      appDetail: { data: null, busy: false },
      appStatusPick: '',
      appStatusReason: '',

      orgs: { q: '', state: '', dup: false, picked: [], region: '', city: '', from: '', to: '', data: [], meta: null, busy: false, error: false },
      orgDetail: { data: null, busy: false },
      orgUnverifyReason: '',

      plans: { data: null },
      subs: { audience: '', state: '', region: '', city: '', from: '', to: '', data: [], meta: null, busy: false, error: false, open: null },
      refunding: null,

      // Payments: the gateway is managed here (keys, on/off), and every order.
      payments: { q: '', status: '', gateway: '', audience: '', region: '', city: '', from: '', to: '', data: [], meta: null, summary: null, busy: false, error: false },
      // Read-only: the gateway and its keys live in the server .env.
      paySettings: { data: null, busy: false, testing: false, test: null, copied: false },

      optionLists: { data: null, busy: false },
      // States and their cities, for the place filters on every list.
      places: {},
      _placesLoading: false,
      // App users, employers and job seekers apart (Users page).
      appStats: null,
      orgDocUploading: false,
      // Which lists have their filter panel open, by state name.
      filtersOpen: {},
      // Companies without a document, and the reminder being written.
      orgNoDocCount: 0,
      orgRemind: { open: false, message: '', sending: false },
      optionListDetail: { data: null, key: '', busy: false },
      newOptionValue: '',

      // The filter sheet the app draws. Reference data edits the *values*
      // under a filter; this edits the filters themselves.
      jobFilters: { data: null, busy: false },
      filterForm: null,
      filterKeyTouched: false,
      filterParamTouched: false,

      pages: { data: [], busy: false },
      faqs: { data: [], busy: false },
      addFaqOpen: false,
      newFaq: { question: '', answer: '' },

      // Admin team & roles. `adminForm` / `roleForm` are the open modals;
      // `errors` holds the server's 422 messages by field.
      team: { tab: 'admins', admins: [], roles: [], sections: [], busy: false, error: false, rowBusy: null },
      adminForm: null,
      roleForm: null,

      // The signed-in admin's own password.
      pwForm: null,

      // ── permissions ─────────────────────────────────────────────────
      /**
       * Whether the signed-in admin's role allows `perm` ("jobs.view",
       * "jobs.approve"). Any action of a section implies its `view` (the
       * server already lists the implied views; this is a fallback for a
       * cached profile). The server checks every request anyway; this only
       * decides what the panel offers.
       */
      can(perm) {
        const a = this.admin
        if (!a) return false
        if (a.is_super_admin) return true
        const granted = a.permissions || []
        if (granted.includes('*') || granted.includes(perm)) return true
        if (perm.endsWith('.view')) {
          const prefix = perm.slice(0, -'view'.length)
          return granted.some((p) => p.startsWith(prefix))
        }
        return false
      },

      /** Whether `view` (a NAV key or a detail view) may be opened. */
      canView(view) {
        const section = sectionOf(view)
        return !!section && this.can(section + '.view')
      },

      /** The sidebar's items, minus the sections this role cannot see. */
      visibleNav() {
        return NAV.filter((item) => this.can(item.section + '.view'))
      },

      /** Where to land: the dashboard if allowed, else the first allowed section. */
      firstAllowedView() {
        if (this.can('dashboard.view')) return 'dashboard'
        const item = NAV.find((n) => this.can(n.section + '.view'))
        return item ? item.key : null
      },

      /** Classes that turn a cross-link to a section this role cannot open into plain text. */
      linkOff(view) {
        return this.canView(view) ? '' : '!cursor-default !text-ink !no-underline pointer-events-none'
      },

      // ── computed ────────────────────────────────────────────────────
      /** The drawer always shows labels: it only exists on small screens. */
      get railed() { return this.collapsed && !this.drawerOpen },

      // ── lifecycle ───────────────────────────────────────────────────
      init() {
        // Alpine reached this component, so the page is going to render —
        // stand down the blank-page guard armed in the Blade view.
        clearTimeout(window.__adminBootTimer)

        this.collapsed = localStorage.getItem(COLLAPSE_KEY) === '1'
        this.token = localStorage.getItem(TOKEN_KEY) || ''

        // Cmd/Ctrl+K from anywhere — the shortcut every operator expects.
        // Registered before the signed-out early return below: it used to sit
        // after it, so after a fresh sign-in the shortcut did nothing until a
        // reload. `$refs` cannot reach into the `x-if` that holds the top bar,
        // hence the plain query.
        document.addEventListener('keydown', (event) => {
          if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            const input = document.querySelector('[x-ref="menuSearch"]')
            if (!input) return
            event.preventDefault()
            input.focus()
          }
        })

        // Browser Back/Forward and hand-edited URLs.
        window.addEventListener('hashchange', () => { if (this.admin) this._applyHash() })

        const cached = localStorage.getItem(ADMIN_KEY)
        if (cached) {
          try { this.admin = JSON.parse(cached) } catch (e) { /* ignore */ }
        }

        if (!this.token) {
          this.admin = null
          this.isRestoring = false
          return
        }

        // Confirm the token still resolves before trusting the cached profile:
        // an admin sign-in elsewhere retires this one's tokens. Nothing is
        // rendered or fetched until it does — the cached profile used to show
        // the dashboard (and fire its requests) under a dead token first.
        const cachedAdmin = this.admin
        this.admin = null
        this.api('/admin/auth/me')
          .then((res) => {
            this.admin = res.data.admin || cachedAdmin
            localStorage.setItem(ADMIN_KEY, JSON.stringify(this.admin))
            if (!this._applyHash()) this.go(this.firstAllowedView())
            this.loadNotifications()
            this._startPolling()
          })
          .catch(() => { this.clearSession() })
          .finally(() => { this.isRestoring = false })
      },

      // ── URL hash routing ────────────────────────────────────────────
      _routeId: null,

      /** Opens whatever `#/view[/id]` names; false when it names nothing. */
      _applyHash() {
        const m = location.hash.match(/^#\/([A-Za-z]+)(?:\/(.+))?$/)
        if (!m) return false
        const [, view, rawId] = m
        const id = rawId ? decodeURIComponent(rawId) : null
        if (view === this.view && id === this._routeId && this.canView(view)) return true
        const known = (DETAIL_OPENERS[view] && id) || NAV.some((n) => n.key === view)
        if (!known) return false
        // A link to a section this role cannot open lands on one it can.
        if (!this.canView(view)) { this.go(this.firstAllowedView()); return true }
        if (DETAIL_OPENERS[view] && id) { this[DETAIL_OPENERS[view]](id); return true }
        this.go(view)
        return true
      },

      _writeHash() {
        const hash = '#/' + this.view + (this._routeId ? '/' + encodeURIComponent(this._routeId) : '')
        if (location.hash !== hash) location.hash = hash
      },

      // ── fetch ───────────────────────────────────────────────────────
      async api(path, opts = {}) {
        const headers = Object.assign({ Accept: 'application/json' }, opts.headers || {})
        let body = opts.body
        if (body !== undefined && !(body instanceof FormData)) {
          headers['Content-Type'] = 'application/json'
          body = JSON.stringify(body)
        }
        if (this.token) headers.Authorization = 'Bearer ' + this.token

        const res = await fetch(API_BASE + path, { ...opts, headers, body })

        let json = null
        try { json = await res.json() } catch (e) { /* empty body */ }

        if (res.status === 401) {
          this.clearSession()
          throw new Error('Your session expired — please sign in again.')
        }
        if (!res.ok) {
          // The role changed under this session (a super admin edited it):
          // re-read it so the menus stop offering what the server refuses.
          if (res.status === 403 && path !== '/admin/auth/me') this.refreshProfile()
          const err = new Error(
            (json && json.message) ||
            (json && json.errors ? Object.values(json.errors).flat().join(' ') : null) ||
            'Something went wrong.',
          )
          err.status = res.status
          // Field messages of a 422, for forms that show them inline.
          err.errors = (json && json.errors) || null
          throw err
        }
        return json
      },

      /** Every list request funnels through here so busy/error handling is uniform. */
      loadList(state, path, params, page) {
        const search = new URLSearchParams()
        Object.entries(params || {}).forEach(([k, v]) => {
          if (v === '' || v === false || v === null || v === undefined) return
          search.set(k, v === true ? '1' : v)
        })
        search.set('page', page || 1)
        search.set('per_page', 20)

        state.busy = true
        state.error = false
        return this.api(`${path}?${search.toString()}`)
          .then((res) => { state.data = res.data; state.meta = res.meta })
          .catch((e) => { state.error = true; this.showToast(e.message, true) })
          .finally(() => { state.busy = false })
      },

      showToast(message, isError = false) {
        this.toast = message
        this.toastError = isError
        clearTimeout(this._toastTimer)
        this._toastTimer = setTimeout(() => { this.toast = '' }, 4000)
      },

      // ── auth actions ────────────────────────────────────────────────
      async login() {
        this.loginBusy = true
        this.loginError = ''
        try {
          const res = await this.api('/admin/auth/login', {
            method: 'POST',
            body: { email: this.loginForm.email.trim(), password: this.loginForm.password },
          })
          this.token = res.data.token
          this.admin = res.data.admin
          localStorage.setItem(TOKEN_KEY, this.token)
          localStorage.setItem(ADMIN_KEY, JSON.stringify(this.admin))
          this.loginForm = { email: '', password: '' }
          // A deep link opened while signed out is honoured after sign-in.
          if (!this._applyHash()) this.go(this.firstAllowedView())
          this.loadNotifications()
          this._startPolling()
        } catch (e) {
          this.loginError = e.message
        }
        this.loginBusy = false
      },

      logout() {
        if (this.token) this.api('/admin/auth/logout', { method: 'POST' }).catch(() => {})
        this.clearSession()
        // A deliberate sign-out forgets where it was; an expired session
        // (clearSession alone) keeps the hash so signing back in returns there.
        history.replaceState(null, '', location.pathname + location.search)
      },

      clearSession() {
        clearInterval(this._poll)
        this._poll = null
        // Cleared so the next session announces from scratch rather than
        // treating the previous operator's backlog as already-seen.
        this._seen = null
        this.token = ''
        this.admin = null
        this.isRestoring = false
        this.profileOpen = false
        this.bellOpen = false
        localStorage.removeItem(TOKEN_KEY)
        localStorage.removeItem(ADMIN_KEY)
        this.view = 'dashboard'
        this._routeId = null
      },

      // ── navigation ──────────────────────────────────────────────────
      go(key, id = null) {
        // A section this role cannot open falls back to one it can.
        if (!this.canView(key)) {
          const fallback = this.firstAllowedView()
          if (!fallback) { this.view = 'noAccess'; this._routeId = null; return }
          key = fallback
          id = null
        }
        // Employers / Job seekers are the Accounts list with its side set.
        const side = ACCOUNT_VIEWS[key]
        if (side !== undefined) {
          const wasAccounts = ACCOUNT_VIEWS[this.view] !== undefined
          if (this.users.role !== side) {
            this.users.role = side
            if (wasAccounts) this.$nextTick(() => this.loadUsers(1))
          }
        }
        this.view = key
        this._routeId = id
        this._writeHash()
        this.drawerOpen = false
        this.bellOpen = false
        this.profileOpen = false
      },

      toggleCollapsed() {
        this.collapsed = !this.collapsed
        localStorage.setItem(COLLAPSE_KEY, this.collapsed ? '1' : '0')
      },

      /** True while `key`'s section is showing, including its detail views. */
      isSection(key) {
        return this.view === key || DETAIL_PARENT[this.view] === key
      },
      isDetail() { return Boolean(DETAIL_PARENT[this.view]) },
      sectionKey() { return DETAIL_PARENT[this.view] || this.view },
      sectionLabel() {
        const item = NAV.find((n) => n.key === this.sectionKey())
        return item ? item.label : ''
      },

      /**
       * The count beside a nav item.
       *
       * `badge: true` shows everything still open (the Notifications item);
       * a string names one queue from the feed's `open` breakdown, so the
       * section that owns a queue badges just its own rather than a combined
       * number repeated in three places.
       */
      badgeCount(item) {
        if (!item.badge || !this.canView(item.key)) return 0
        if (item.badge === true) return this.actionTotal
        return this.openWork[item.badge] || 0
      },

      searchMatches() {
        const term = this.searchQuery.trim().toLowerCase()
        if (!term) return []
        return this.visibleNav().filter(
          (item) =>
            item.label.toLowerCase().includes(term) ||
            (item.keywords || []).some((k) => k.includes(term)),
        )
      },
      moveSearch(delta) {
        const matches = this.searchMatches()
        if (matches.length === 0) return
        this.searchHighlight = (this.searchHighlight + delta + matches.length) % matches.length
      },
      openSearchHit() {
        const matches = this.searchMatches()
        if (matches.length === 0) return
        this.go(matches[this.searchHighlight].key)
        this.searchQuery = ''
        this.searchOpen = false
      },

      /** The dashboard's quick actions this role can follow. */
      quickActions() {
        return this.QUICK_ACTIONS.filter((a) => this.canView(a.view))
      },

      runQuickAction(action) {
        if (!this.canView(action.view)) return
        if (action.filter) Object.assign(this[this.stateFor(action.view)], action.filter)
        this.go(action.view)
      },
      stateFor(view) {
        return { organisations: 'orgs', applications: 'apps', jobs: 'jobs' }[view] || view
      },

      /**
       * Opens whatever a notification is about. The server names the target as
       * `{view, id}` rather than a URL, so the panel does not have to parse
       * routes belonging to a different frontend.
       */
      openNotification(row) {
        const link = row.link || {}
        if (!link.view || !this.canView(link.view)) return
        if (link.view === 'organisations' && link.id) return this.openOrganisation(link.id)
        if (link.view === 'jobs' && link.id) return this.openJob(link.id)
        if (link.view === 'users' && link.id) return this.openUser(link.id)
        if (link.view) return this.go(link.view)
      },

      /** Which glyph a feed row gets, by event type. */
      notificationIcon(type) {
        return {
          'user.registered': 'users',
          'organisation.registered': 'badgeCheck',
          'job.submitted': 'briefcase',
        }[type] || 'bell'
      },

      // ── shared display helpers ──────────────────────────────────────
      fmtNumber, fmtDate, fmtDateTime, timeAgo, shortDay, initials,

      /**
       * The status-dot idiom: a bare 7px circle followed by a caption label.
       * No ring, no background pill — semantic colour is rationed to these.
       * Returned as markup so a template can drop it into any cell.
       */
      statusDot(status, kind) {
        if (!status) return ''
        const map = kind === 'application' ? APPLICATION_DOTS : JOB_DOTS
        const labels = kind === 'application' ? APPLICATION_LABELS : JOB_LABELS
        const label = labels[status] || status
        const color = map[status] || '#9A9A9E'
        return (
          '<span class="inline-flex items-center gap-[6px] whitespace-nowrap">' +
          `<span class="h-[7px] w-[7px] shrink-0 rounded-full" style="background:${color}"></span>` +
          `<span class="text-caption capitalize text-ink-secondary">${label}</span></span>`
        )
      },

      trendClass(value) {
        if (Math.round(value) === 0) return 'bg-surface-muted text-ink-muted'
        return value > 0 ? 'bg-success-bg text-success' : 'bg-danger-bg text-danger'
      },

      welcomeTitle() {
        const first = this.admin && this.admin.name ? this.admin.name.trim().split(/\s+/)[0] : ''
        return 'Welcome back' + (first ? `, ${first}` : '')
      },

      // ── dashboard ───────────────────────────────────────────────────
      loadDashboard() {
        if (!this.can('dashboard.view')) return
        // The app-user tiles come from the Users section's endpoint.
        if (this.can('users.view')) this.loadAppStats()
        this.dash.busy = true
        this.dash.error = false
        this.api('/admin/dashboard?days=' + this.dash.days)
          .then((res) => { this.dash.data = res.data })
          .catch((e) => { this.dash.error = true; this.showToast(e.message, true) })
          .finally(() => { this.dash.busy = false })
      },

      /**
       * Percentage change between the first and second half of a series.
       *
       * Deliberately halves the window rather than comparing the last point to
       * the first: one quiet day at either end would swing the figure wildly
       * and the arrow would be noise. Null when there is no prior period —
       * "up ∞%" from zero is not information.
       */
      trendOf(series) {
        if (!series || series.length < 4) return null
        const mid = Math.floor(series.length / 2)
        const sum = (rows) => rows.reduce((t, d) => t + d.count, 0)
        const before = sum(series.slice(0, mid))
        const after = sum(series.slice(mid))
        if (before === 0) return null
        return ((after - before) / before) * 100
      },

      dashCards() {
        if (!this.dash.data) return []
        const t = this.dash.data.totals
        const s = this.dash.data.series
        return [
          { key: 'applications', feature: true, label: 'Applications', to: 'applications',
            value: fmtNumber(t.applications.total),
            delta: `${fmtNumber(t.applications.new)} in this range`,
            icon: 'clipboard', spark: s.applications.map((d) => d.count),
            trend: this.trendOf(s.applications) },
          { key: 'users', label: 'Users', to: 'users',
            value: fmtNumber(t.users.total), delta: `${fmtNumber(t.users.new)} new`,
            icon: 'users', spark: s.users.map((d) => d.count), trend: this.trendOf(s.users) },
          { key: 'jobs', label: 'Active jobs', to: 'jobs',
            value: fmtNumber(t.jobs.active), delta: `of ${fmtNumber(t.jobs.total)} posted`,
            icon: 'briefcase', spark: s.jobs.map((d) => d.count), trend: this.trendOf(s.jobs) },
          { key: 'orgs', label: 'Verified companies', to: 'organisations',
            value: fmtNumber(t.organisations.verified),
            delta: `of ${fmtNumber(t.organisations.total)} registered`,
            icon: 'badgeCheck', spark: null, trend: null },
          // App users, employers and job seekers apart (signed in on the app).
          ...(this.appStats ? [
            { key: 'appEmployers', label: 'Employer app users', to: 'employers',
              value: fmtNumber(this.appStats.recruiter.on_app),
              delta: `of ${fmtNumber(this.appStats.recruiter.accounts)} employers · +${fmtNumber(this.appStats.recruiter.new_on_app_7_days)} this week`,
              icon: 'smartphone', spark: null, trend: null },
            { key: 'appSeekers', label: 'Job seeker app users', to: 'jobSeekers',
              value: fmtNumber(this.appStats.candidate.on_app),
              delta: `of ${fmtNumber(this.appStats.candidate.accounts)} job seekers · +${fmtNumber(this.appStats.candidate.new_on_app_7_days)} this week`,
              icon: 'smartphone', spark: null, trend: null },
          ] : []),
        ]
      },

      /**
       * The operator's own to-do list, and only that.
       *
       * Nothing about applications is here any more. "Stuck applications",
       * "no interview set" and "silent chats" all described somebody else's
       * work — an application belongs to the recruiter who owns the posting,
       * and an admin moving it is an intervention rather than routine. They
       * also made up most of the row, so the numbers an operator can actually
       * clear were the minority on their own dashboard.
       *
       * What is left either blocks a candidate from seeing something (an
       * unverified employer, an unapproved posting) or is a data fault only an
       * admin can see (a posting with no coordinates drops out of distance
       * sorting silently).
       *
       * The dashboard endpoint still returns the dropped counts; they are
       * simply not rendered, so nothing had to change server-side.
       */
      attentionItems() {
        if (!this.dash.data) return []
        const a = this.dash.data.attention
        const defs = [
          { key: 'pending_verification', view: 'organisations', label: 'Awaiting verification', icon: 'badgeCheck',
            go: () => { this.orgs.state = 'pending'; this.go('organisations') } },
          { key: 'paid_awaiting_document', view: 'jobs', label: 'Paid — call for document', icon: 'fileText',
            go: () => { this.jobs.stage = 'paid_document_missing'; this.go('jobs') } },
          { key: 'live_without_document', view: 'jobs', label: 'Live without document — call', icon: 'fileText',
            go: () => { this.jobs.stage = 'live_document_missing'; this.go('jobs') } },
          { key: 'unverified_no_document', view: 'organisations', label: 'No business document', icon: 'fileText',
            go: () => { this.orgs.state = 'no_document'; this.go('organisations') } },
          { key: 'zero_applicant_active_jobs', view: 'jobs', label: 'Zero applicants', icon: 'briefcase',
            go: () => { this.jobs.zero = true; this.go('jobs') } },
          { key: 'jobs_without_coordinates', view: 'jobs', label: 'Missing location', icon: 'mapPinOff',
            go: () => { this.jobs.missingCoords = true; this.go('jobs') } },
        ]
        return defs
          // Only queues this role can open: the rest are someone else's work.
          .filter((d) => this.canView(d.view))
          .filter((d) => (a[d.key] || 0) > 0)
          .map((d) => ({ ...d, count: a[d.key] }))
      },

      activitySeries() {
        if (!this.dash.data) return []
        return this.dash.data.series[this.dash.tab] || []
      },
      activityTotal() { return this.activitySeries().reduce((sum, d) => sum + d.count, 0) },
      activityPeak() { return Math.max(...this.activitySeries().map((d) => d.count), 0) },

      // ── chart geometry ──────────────────────────────────────────────

      /** Sparkline points in a 0–100 box, for the stat tiles. */
      sparkPoints(values) {
        const max = Math.max(...values, 1)
        const min = Math.min(...values, 0)
        const range = max - min || 1
        return values
          .map((v, i) => `${(i / (values.length - 1)) * 100},${100 - ((v - min) / range) * 100}`)
          .join(' ')
      },
      sparkArea(values) {
        return `${this.sparkPoints(values)} 100,100 0,100`
      },

      /**
       * The activity area chart. Everything is in a 0–100 user space that the
       * SVG stretches to the card, so the template never does arithmetic.
       */
      areaChart() {
        const series = this.activitySeries()
        if (series.length === 0) {
          return { points: [], line: '', area: '', gridY: [], yTicks: [], xLabels: [] }
        }

        const max = niceMax(Math.max(...series.map((d) => d.count), 1))
        const points = series.map((d, i) => ({
          x: series.length === 1 ? 50 : (i / (series.length - 1)) * 100,
          y: 100 - (d.count / max) * 100,
          count: d.count,
          date: d.date,
        }))

        const line = points.map((p) => `${p.x},${p.y}`).join(' ')
        const area = `${line} 100,100 0,100`

        // Five rules, matching the tick count Recharts settles on at this height.
        const steps = 4
        const gridY = []
        const yTicks = []
        for (let i = 0; i <= steps; i++) {
          const y = (i / steps) * 100
          gridY.push(y)
          yTicks.push({ y, value: Math.round(max - (i / steps) * max) })
        }

        // Thinned so labels never collide, standing in for `minTickGap`.
        const every = Math.max(1, Math.ceil(series.length / 6))
        const xLabels = series.filter((_, i) => i % every === 0).map((d) => shortDay(d.date))

        return { points, line, area, gridY, yTicks, xLabels }
      },

      /**
       * The area chart as a complete SVG string.
       *
       * Built here rather than from `<template x-for>` elements in the Blade
       * view because a `<template>` written inside an `<svg>` is parsed into
       * the SVG namespace, where it is an unknown element with no `.content`
       * fragment — Alpine's `x-for` then silently renders nothing. Returning
       * markup for `x-html` sidesteps the namespace entirely, and stays
       * reactive: Alpine re-runs this whenever the series or the tab changes.
       */
      areaSvg() {
        const chart = this.areaChart()
        if (chart.points.length === 0) return ''

        const grid = chart.gridY
          .map((y) => `<line x1="0" y1="${y}" x2="100" y2="${y}" stroke="#EDEDEF" stroke-width="1" vector-effect="non-scaling-stroke"/>`)
          .join('')

        return (
          '<svg viewBox="0 0 100 100" preserveAspectRatio="none" class="h-full w-full" aria-hidden="true">' +
          '<defs><linearGradient id="fillRed" x1="0" y1="0" x2="0" y2="1">' +
          '<stop offset="0%" stop-color="#EB0401" stop-opacity="0.4"/>' +
          '<stop offset="100%" stop-color="#EB0401" stop-opacity="0"/>' +
          '</linearGradient></defs>' +
          // Horizontal rules only — a vertical grid competes with the fill.
          grid +
          `<polygon points="${chart.area}" fill="url(#fillRed)"/>` +
          `<polyline points="${chart.line}" fill="none" stroke="#EB0401" stroke-width="2" ` +
          'stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>' +
          '</svg>'
        )
      },

      /** The status donut as a complete SVG string — see [areaSvg] for why. */
      donutSvg() {
        const pie = this.statusPie()
        if (pie.total === 0) return ''

        const rings = pie.slices
          .map(
            (slice) =>
              `<circle cx="84" cy="84" r="${pie.radius}" fill="none" stroke="${slice.color}" ` +
              `stroke-width="${pie.thickness}" stroke-dasharray="${slice.dash}" ` +
              `stroke-dashoffset="${slice.offset}"/>`,
          )
          .join('')

        // -90deg so the first wedge starts at twelve o'clock, as Recharts does.
        return (
          '<svg viewBox="0 0 168 168" class="h-full w-full -rotate-90" aria-hidden="true">' +
          rings +
          '</svg>'
        )
      },

      /**
       * The status donut. Wedges are dash-array arcs on one circle rather than
       * paths — which is what makes the 3° padding gap between them trivial.
       */
      statusPie() {
        const rows = (this.dash.data && this.dash.data.distributions.application_status) || []
        const total = rows.reduce((sum, d) => sum + d.count, 0)
        if (total === 0) return { total: 0, slices: [], radius: 66, thickness: 28 }

        // innerRadius 52 / outerRadius 80 in a 168px box -> a 66px mid-line
        // with a 28px stroke, which draws the same ring.
        const radius = 66
        const thickness = 28
        const circumference = 2 * Math.PI * radius
        const gap = circumference * (3 / 360) // paddingAngle={3}

        let consumed = 0
        const slices = rows.map((row) => {
          const fraction = row.count / total
          const length = Math.max(0, fraction * circumference - gap)
          const slice = {
            status: row.status,
            label: row.label,
            count: row.count,
            percent: Math.round(fraction * 100),
            color: APPLICATION_DOTS[row.status] || '#9A9A9E',
            dash: `${length} ${circumference - length}`,
            offset: -consumed,
          }
          consumed += fraction * circumference
          return slice
        })

        return { total, slices, radius, thickness }
      },

      /** Profile-strength bands, as bar heights in percent. */
      histogram() {
        const rows = (this.dash.data && this.dash.data.distributions.profile_strength) || []
        const max = niceMax(Math.max(...rows.map((d) => d.count), 1))

        const bars = rows.map((row, i) => ({
          bucket: row.bucket,
          count: row.count,
          height: (row.count / max) * 100,
          // A stronger red the fuller the profile — the x-axis restated as
          // colour, so the shape reads before the labels do.
          opacity: 0.35 + (i / Math.max(rows.length - 1, 1)) * 0.65,
          center: ((i + 0.5) / Math.max(rows.length, 1)) * 100,
        }))

        const steps = 4
        const yTicks = []
        for (let i = 0; i <= steps; i++) {
          yTicks.push({ y: (i / steps) * 100, value: Math.round(max - (i / steps) * max) })
        }

        return { bars, yTicks }
      },

      /** Jobs against applications per city, scaled to the larger of the two. */
      pairedBars(rows, labelKey) {
        if (!rows || rows.length === 0) return []
        const max = Math.max(...rows.map((r) => Math.max(r.jobs, r.applications)), 1)
        return rows.map((r) => ({
          label: r[labelKey],
          jobs: r.jobs,
          applications: r.applications,
          jobsPct: (r.jobs / max) * 100,
          applicationsPct: (r.applications / max) * 100,
        }))
      },
      topCities() {
        return this.pairedBars(
          (this.dash.data && this.dash.data.distributions.top_cities) || [], 'city')
      },
      topRoles() {
        return this.pairedBars(
          (this.dash.data && this.dash.data.distributions.top_roles) || [], 'role')
      },

      // ── users ───────────────────────────────────────────────────────
      /** Loads the state → cities list once, for the place filters. */
      ensurePlaces() {
        // The state / city list is served by the Users section.
        if (!this.can('users.view')) return
        if (Object.keys(this.places).length || this._placesLoading) return
        this._placesLoading = true
        this.api('/admin/places')
          .then((res) => { this.places = res.data || {} })
          .catch(() => {})
          .finally(() => { this._placesLoading = false })
      },

      /** How many filters are set on a list (search and sorting aside). */
      activeFilterCount(s) {
        // On Employers / Job seekers the side is the page, not a filter.
        const sidePage = s === this.users && ACCOUNT_VIEWS[this.view]
        return Object.entries(s || {}).filter(([k, v]) =>
          !FILTER_IGNORED.includes(k) && !(sidePage && k === 'role')
          && v !== '' && v !== false && v !== null && v !== undefined).length
      },

      /** Clears every filter on a list and reloads it. */
      clearFilters(s, loader) {
        Object.keys(s).forEach((k) => {
          if (FILTER_IGNORED.includes(k)) return
          if (typeof s[k] === 'boolean') s[k] = false
          else if (typeof s[k] === 'string') s[k] = ''
        })
        if ('orgName' in s) s.orgName = ''
        if (s === this.users && ACCOUNT_VIEWS[this.view]) s.role = ACCOUNT_VIEWS[this.view]
        this[loader](1)
      },

      /** The place and date filters every list shares. */
      placeParams(s) {
        return { region: s.region, city: s.city, from: s.from, to: s.to }
      },

      loadUsers(page = 1) {
        return this.loadList(this.users, '/admin/users', {
          query: this.users.q,
          role: this.users.role,
          on_app: this.users.onApp,
          verified: this.users.verified,
          sort: this.users.sort,
          ...this.placeParams(this.users),
        }, page)
      },

      loadAppStats() {
        if (!this.can('users.view')) return
        this.api('/admin/users/app-stats')
          .then((res) => { this.appStats = res.data })
          .catch(() => {})
      },

      openUser(id) {
        if (!this.canView('userDetail')) return
        this.go('userDetail', id)
        // Only blanked for a different record: a refresh after an action keeps
        // the page up instead of flashing back to the loader.
        if (this.userDetail.data?.account?.id !== id) this.userDetail.data = null
        this.userDetail.busy = true
        this.api('/admin/users/' + id)
          .then((res) => { this.userDetail.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.userDetail.busy = false })
      },

      revokeTokens() {
        if (!confirm('Sign this account out of every device?')) return
        this.api('/admin/users/' + this.userDetail.data.account.id + '/revoke-tokens', { method: 'POST' })
          .then((res) => this.showToast(res.message || 'Done.'))
          .catch((e) => this.showToast(e.message, true))
      },

      // ── jobs ────────────────────────────────────────────────────────
      // The list's filters, minus the stage — the stage chips count within them.
      jobListFilters() {
        return {
          query: this.jobs.q,
          status: this.jobs.status,
          zero_applicants: this.jobs.zero,
          unverified_employer: this.jobs.unverified,
          missing_coordinates: this.jobs.missingCoords,
          organisation: this.jobs.org,
          plan: this.jobs.plan,
          ...this.placeParams(this.jobs),
        }
      },

      loadJobs(page = 1) {
        this.loadJobStages()
        return this.loadList(this.jobs, '/admin/jobs', { ...this.jobListFilters(), stage: this.jobs.stage }, page)
      },

      /** All of one company's jobs, from its page. */
      viewCompanyJobs(org) {
        if (!this.canView('jobs')) return
        Object.assign(this.jobs, {
          org: org.id, orgName: org.name, q: '', status: '', stage: '',
          zero: false, unverified: false, missingCoords: false,
          plan: '', region: '', city: '', from: '', to: '',
        })
        this.go('jobs')
      },

      clearJobCompany() {
        this.jobs.org = ''
        this.jobs.orgName = ''
        this.loadJobs(1)
      },

      /** Payment × business document — the client's posting statuses. */
      loadJobStages() {
        const search = new URLSearchParams()
        Object.entries(this.jobListFilters()).forEach(([k, v]) => {
          if (v === '' || v === false || v === null || v === undefined) return
          search.set(k, v === true ? '1' : v)
        })
        this.api('/admin/jobs/stages?' + search.toString())
          .then((res) => { this.jobStages = res.data.stages || [] })
          .catch(() => {})
      },

      pickJobStage(stage) {
        this.jobs.stage = this.jobs.stage === stage ? '' : stage
        this.loadJobs(1)
      },

      /** Colour of a stage pill — red where the employer owes something. */
      stageTone(stage) {
        return {
          payment_pending: 'bg-warning-bg text-warning',
          paid_document_missing: 'bg-danger-bg text-danger',
          posted_document_missing: 'bg-danger-bg text-danger',
          live_document_missing: 'bg-warning-bg text-warning',
          document_under_review: 'bg-warning-bg text-warning',
          document_verified: 'bg-primary-light text-primary-dark',
          live: 'bg-success-bg text-success',
        }[stage] || 'bg-surface-muted text-ink-secondary'
      },

      // ── plans & pricing ─────────────────────────────────────────────
      loadPricing() {
        const p = this.pricing
        p.busy = true
        this.api('/admin/plans')
          .then((res) => this._setPricing(res.data))
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { p.busy = false })
      },

      _setPricing(data) {
        const p = this.pricing
        p.form = data.form
        p.plans = data.plans || { recruiter: [], jobSeeker: [] }
        p.preview = data.preview
      },

      /** The free limits, job live days and resume price. */
      savePricing() {
        const p = this.pricing
        if (p.saving || !p.form) return
        p.saving = true
        this.api('/admin/plans', { method: 'PUT', body: p.form })
          .then((res) => { this._setPricing(res.data); this.showToast(res.message || 'Saved.') })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { p.saving = false })
      },

      /** Opens the plan form: a new plan on [audience], or [plan] to edit. */
      openPlanEditor(audience, plan = null) {
        const side = this.pricing.plans[audience] || []
        this.pricing.edit = plan
          ? {
              id: plan.id, audience, name: plan.name, price: plan.price, days: plan.days,
              unlimited: plan.job_posts == null, job_posts: plan.job_posts || 5,
              includes_resume: !!plan.includes_resume, featuresText: (plan.features || []).join('\n'),
              is_active: !!plan.is_active, is_popular: !!plan.is_popular, sort_order: plan.sort_order,
            }
          : {
              id: null, audience, name: '', price: null, days: 30, unlimited: true, job_posts: 5,
              includes_resume: false, featuresText: '', is_active: true, is_popular: false,
              sort_order: side.reduce((m, x) => Math.max(m, x.sort_order || 0), 0) + 1,
            }
      },

      /** One line saying what buyers get, from the form as typed. */
      planEditorSummary() {
        const e = this.pricing.edit
        if (!e) return ''
        const price = '₹' + (Number(e.price) || 0).toLocaleString('en-IN')
        const what = e.audience === 'recruiter'
          ? (e.unlimited ? 'unlimited job posts' : (Number(e.job_posts) || 0) + ' job posts')
          : 'unlimited job applications' + (e.includes_resume ? ' and the watermark-free resume' : '')
        return (e.name || 'This plan') + ': ' + price + ' (incl. GST) for ' + what + ' for ' + (Number(e.days) || 0) + ' days.'
          + (e.is_active ? '' : ' Not on sale until activated.')
      },

      savePlan() {
        const p = this.pricing
        const e = p.edit
        if (!e || p.editSaving) return
        const body = {
          name: e.name, price: e.price, days: e.days,
          features: (e.featuresText || '').split('\n').map((s) => s.trim()).filter(Boolean),
          is_active: !!e.is_active, is_popular: !!e.is_popular, sort_order: Number(e.sort_order) || 0,
        }
        if (e.audience === 'recruiter') body.job_posts = e.unlimited ? null : (Number(e.job_posts) || null)
        else body.includes_resume = !!e.includes_resume
        if (!e.id) body.audience = e.audience
        p.editSaving = true
        this.api(e.id ? '/admin/plans/items/' + e.id : '/admin/plans/items', { method: e.id ? 'PATCH' : 'POST', body })
          .then((res) => { this._setPricing(res.data); p.edit = null; this.showToast(res.message || 'Saved.') })
          .catch((err) => this.showToast(err.message, true))
          .finally(() => { p.editSaving = false })
      },

      /**
       * Moves a plan one place up (-1) or down (+1) on its side and saves the
       * whole order — the order users see on the website and in the app.
       */
      movePlan(sideKey, index, dir) {
        const p = this.pricing
        const list = p.plans[sideKey] || []
        const to = dir === 'top' ? 0 : index + dir
        if (p.rowBusy || to < 0 || to >= list.length || to === index) return
        const ids = list.map((x) => x.id)
        if (dir === 'top') ids.unshift(ids.splice(index, 1)[0])
        else [ids[index], ids[to]] = [ids[to], ids[index]]
        this._savePlanOrder(sideKey, ids, list[index].id)
      },

      /** Puts a side's plans cheapest first (same price: shorter plan first). */
      sortPlansByPrice(sideKey) {
        const list = [...(this.pricing.plans[sideKey] || [])]
        if (this.pricing.rowBusy || list.length < 2) return
        list.sort((a, b) => (Number(a.price) - Number(b.price)) || ((a.days || 0) - (b.days || 0)))
        this._savePlanOrder(sideKey, list.map((x) => x.id), 'sort')
      },

      _savePlanOrder(sideKey, ids, busyKey) {
        const p = this.pricing
        p.rowBusy = busyKey
        this.api('/admin/plans/order', { method: 'PUT', body: { audience: sideKey, ids } })
          .then((res) => { this._setPricing(res.data); this.showToast(res.message || 'Order saved.') })
          .catch((err) => this.showToast(err.message, true))
          .finally(() => { p.rowBusy = null })
      },

      // ── district prices ─────────────────────────────────────────────
      loadZones() {
        const z = this.zones
        z.busy = true
        this.api('/admin/price-zones')
          .then((res) => this._setZones(res.data))
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { z.busy = false })
        this.loadPriceLocations()
      },

      _setZones(data) {
        const z = this.zones
        z.data = data
        const draft = {
          zones: data.zones.map((x) => ({ key: String(x.id), name: x.name, percent: x.percent, is_default: !!x.is_default })),
          state: {}, district: {},
        }
        for (const a of data.areas) {
          if (a.district === '') draft.state[a.state] = String(a.zone_id)
          else draft.district[a.state + '|' + a.district] = String(a.zone_id)
        }
        z.draft = draft
        z.dirty = false
      },

      zoneStates() {
        const z = this.zones
        if (!z.data) return []
        const q = (z.q || '').trim().toLowerCase()
        return Object.keys(z.data.states).filter((s) => !q || s.toLowerCase().includes(q)
          || z.data.states[s].some((d) => d.toLowerCase().includes(q)))
      },

      zoneDistricts(state) {
        const q = (this.zones.q || '').trim().toLowerCase()
        const all = this.zones.data?.states[state] || []
        if (!q || state.toLowerCase().includes(q)) return all
        return all.filter((d) => d.toLowerCase().includes(q))
      },

      defaultZoneKey() {
        return (this.zones.draft?.zones.find((x) => x.is_default) || this.zones.draft?.zones[0] || {}).key
      },

      zoneByKey(key) {
        return this.zones.draft?.zones.find((x) => x.key === key) || null
      },

      /** "Metro (+20%)" */
      zoneText(key) {
        const zone = this.zoneByKey(key)
        if (!zone) return ''
        const p = Number(zone.percent) || 0
        return (zone.name || 'Zone') + ' (' + (p === 0 ? 'same price' : (p > 0 ? '+' : '−') + Math.abs(p) + '%') + ')'
      },

      stateZone(state) {
        return this.zones.draft.state[state] || this.defaultZoneKey()
      },

      setStateZone(state, key) {
        const d = this.zones.draft
        if (key === this.defaultZoneKey()) delete d.state[state]
        else d.state[state] = key
        this.zones.dirty = true
      },

      districtZone(state, district) {
        return this.zones.draft.district[state + '|' + district] || ''
      },

      setDistrictZone(state, district, key) {
        const d = this.zones.draft
        if (!key) delete d.district[state + '|' + district]
        else d.district[state + '|' + district] = key
        this.zones.dirty = true
      },

      /** How many of [state]'s districts are in a zone of their own. */
      districtOverrides(state) {
        const pre = state + '|'
        return Object.keys(this.zones.draft.district).filter((k) => k.startsWith(pre)).length
      },

      addZone() {
        this.zones.draft.zones.push({ key: 'new' + Date.now(), name: '', percent: 0, is_default: false })
        this.zones.dirty = true
      },

      removeZone(i) {
        const d = this.zones.draft
        const zone = d.zones[i]
        if (!zone || zone.is_default) return
        if (!confirm(`Delete the ${zone.name || 'new'} zone?\n\nIts states and districts go back to the default zone.`)) return
        d.zones.splice(i, 1)
        for (const k of Object.keys(d.state)) if (d.state[k] === zone.key) delete d.state[k]
        for (const k of Object.keys(d.district)) if (d.district[k] === zone.key) delete d.district[k]
        this.zones.dirty = true
      },

      setDefaultZone(i) {
        const d = this.zones.draft
        const key = d.zones[i].key
        d.zones.forEach((x, j) => { x.is_default = j === i })
        for (const k of Object.keys(d.state)) if (d.state[k] === key) delete d.state[k]
        this.zones.dirty = true
      },

      /** A plan's price with [percent] on it, to the rupee — as the server does it. */
      zonePrice(paise, percent) {
        const p = Number(percent) || 0
        const out = p === 0 ? paise : Math.max(100, Math.round(paise * (100 + p) / 100 / 100) * 100)
        return '₹' + (out / 100).toLocaleString('en-IN')
      },

      saveZones() {
        const z = this.zones
        if (z.saving || !z.draft) return
        const areas = []
        for (const [state, zone] of Object.entries(z.draft.state)) areas.push({ state, district: '', zone })
        for (const [k, zone] of Object.entries(z.draft.district)) {
          const [state, district] = k.split('|')
          areas.push({ state, district, zone })
        }
        const zones = z.draft.zones.map((x) => ({ key: x.key, name: x.name, percent: Number(x.percent) || 0, is_default: !!x.is_default }))
        z.saving = true
        this.api('/admin/price-zones', { method: 'PUT', body: { zones, areas } })
          .then((res) => {
            this._setZones(res.data)
            this.showToast(res.message || 'Saved.')
            if (z.check.result) this.checkZonePrice()
            this.loadPriceLocations()
          })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { z.saving = false })
      },

      checkZonePrice() {
        const c = this.zones.check
        if (c.busy || !c.state) return
        const q = new URLSearchParams({ state: c.state })
        if (c.district) q.set('district', c.district)
        c.busy = true
        this.api('/admin/price-zones/check?' + q.toString())
          .then((res) => { c.result = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { c.busy = false })
      },

      loadPriceLocations(page = 1) {
        const l = this.zones.locs
        const q = new URLSearchParams({ status: l.status, page: String(page) })
        if (l.q.trim()) q.set('q', l.q.trim())
        l.busy = true
        this.api('/admin/price-locations?' + q.toString())
          .then((res) => { l.rows = res.data || []; l.meta = res.meta || null; l.counts = res.counts || null })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { l.busy = false })
      },

      openLocationFix(row) {
        this.zones.locs.fix = { id: row.id, who: (row.user.name || row.user.phone || 'User'), state: row.state || '', district: row.district || '', saving: false }
      },

      saveLocationFix(clear = false) {
        const l = this.zones.locs
        const f = l.fix
        if (!clear && (!f || !f.state)) return
        const id = clear ? clear : f.id
        const body = clear ? { clear: true } : { state: f.state, district: f.district || null }
        if (f) f.saving = true
        this.api('/admin/price-locations/' + id, { method: 'PUT', body })
          .then((res) => {
            this.showToast(res.message || 'Saved.')
            l.fix = null
            this.loadPriceLocations(l.meta?.page || 1)
          })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { if (l.fix) l.fix.saving = false })
      },

      locationStatusText(status) {
        return { unclear: 'District not found', mismatch: 'Pincode / state mismatch', fixed: 'Set by admin', ok: 'OK' }[status] || status
      },

      togglePlanActive(plan) {
        const p = this.pricing
        if (p.rowBusy) return
        if (plan.is_active && !confirm(`Deactivate the ${plan.name} plan?\n\nIt will no longer be sold. Whoever bought it keeps it until it ends.`)) return
        p.rowBusy = plan.id
        this.api('/admin/plans/items/' + plan.id, { method: 'PATCH', body: { is_active: !plan.is_active } })
          .then((res) => { this._setPricing(res.data); this.showToast(res.message || 'Saved.') })
          .catch((err) => this.showToast(err.message, true))
          .finally(() => { p.rowBusy = null })
      },

      deletePlan(plan) {
        const p = this.pricing
        if (p.rowBusy || !confirm(`Delete the ${plan.name} plan? This cannot be undone.`)) return
        p.rowBusy = plan.id
        this.api('/admin/plans/items/' + plan.id, { method: 'DELETE' })
          .then((res) => { this._setPricing(res.data); this.showToast(res.message || 'Deleted.') })
          .catch((err) => this.showToast(err.message, true))
          .finally(() => { p.rowBusy = null })
      },

      openJob(id) {
        if (!this.canView('jobDetail')) return
        this.go('jobDetail', id)
        if (this.jobDetail.data?.job?.id !== id) this.jobDetail.data = null  // see openUser
        this.jobDetail.busy = true
        this.jobStatusPick = ''
        this.jobExpiryPick = ''
        this.api('/admin/jobs/' + id)
          .then((res) => {
            this.jobDetail.data = res.data
            // Prefilled with the current expiry: the date is shown nowhere
            // else, and an empty box made "Save" silently clear it.
            this.jobExpiryPick = (res.data.job.expires_at || '').slice(0, 10)
          })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.jobDetail.busy = false })
      },

      /**
       * `withoutDocument`: publish before the company is verified. The job
       * stays live `document_grace_days` for the employer to upload it, with
       * daily reminders; after that it is hidden until the document arrives.
       */
      approveJob(withoutDocument = false) {
        const job = this.jobDetail.data.job
        const id = job.id
        if (withoutDocument && !confirm(
          `Approve without the business document?\n\nThe job goes live now. ${this.jobDetail.data.employer?.name || 'The employer'} `
          + `gets ${job.document_grace_days} days to upload the document and is reminded until then. `
          + 'If it does not come, the job is hidden from candidates until it does.',
        )) return
        this.api('/admin/jobs/' + id + '/approve', { method: 'POST', body: withoutDocument ? { without_document: true } : undefined })
          .then((res) => { this.showToast(res.message || 'Approved.'); this.openJob(id); this.loadNotifications() })
          .catch((e) => this.showToast(e.message, true))
      },

      rejectJob() {
        const reason = prompt('Rejection reason (min 4 characters):')
        if (!reason || reason.trim().length < 4) return
        const id = this.jobDetail.data.job.id
        this.api('/admin/jobs/' + id + '/reject', { method: 'POST', body: { reason: reason.trim() } })
          .then((res) => { this.showToast(res.message || 'Rejected.'); this.openJob(id); this.loadNotifications() })
          .catch((e) => this.showToast(e.message, true))
      },

      /**
       * Switches a posting on (active) or off (paused) for candidates. An
       * admin switching it on also takes it off its plan's clock.
       */
      toggleJobLive(job, after) {
        const on = job.status !== 'active'
        if (!confirm(on
          ? `Activate ${job.code}? It will be shown to job seekers again.`
          : `Deactivate ${job.code}? Job seekers will no longer see it or be able to apply.`)) return
        this.api('/admin/jobs/' + job.id + '/status', {
          method: 'PATCH',
          body: { status: on ? 'active' : 'paused', reason: on ? 'Activated by admin' : 'Deactivated by admin' },
        })
          .then((res) => { this.showToast(res.message || 'Updated.'); if (after) after() })
          .catch((e) => this.showToast(e.message, true))
      },

      /** Adds (or replaces) a company's document from the admin side. */
      uploadOrgDocument(event) {
        const file = event.target.files && event.target.files[0]
        event.target.value = ''
        if (!file || this.orgDocUploading) return
        const id = this.orgDetail.data.organisation.id
        const form = new FormData()
        form.append('file', file)
        this.orgDocUploading = true
        this.api('/admin/organisations/' + id + '/document', { method: 'POST', body: form })
          .then((res) => { this.showToast(res.message || 'Document saved.'); this.openOrganisation(id) })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.orgDocUploading = false })
      },

      setJobStatus() {
        if (!this.jobStatusPick) return
        const id = this.jobDetail.data.job.id
        this.api('/admin/jobs/' + id + '/status', {
          method: 'PATCH',
          body: { status: this.jobStatusPick, reason: prompt('Reason (optional):') || '' },
        })
          .then((res) => { this.showToast(res.message || 'Updated.'); this.jobStatusPick = ''; this.openJob(id) })
          .catch((e) => this.showToast(e.message, true))
      },

      setJobExpiry() {
        const id = this.jobDetail.data.job.id
        this.api('/admin/jobs/' + id + '/expiry', {
          method: 'PATCH', body: { expires_at: this.jobExpiryPick || null },
        })
          .then((res) => { this.showToast(res.message || 'Expiry updated.'); this.openJob(id) })
          .catch((e) => this.showToast(e.message, true))
      },

      // ── applications ────────────────────────────────────────────────
      loadApplications(page = 1) {
        return this.loadList(this.apps, '/admin/applications', {
          query: this.apps.q,
          status: this.apps.status,
          stuck: this.apps.stuck,
          missing_interview: this.apps.missingInterview,
          ...this.placeParams(this.apps),
        }, page)
      },

      openApplication(reference) {
        if (!this.canView('applicationDetail')) return
        this.go('applicationDetail', reference)
        if (this.appDetail.data?.application?.reference !== reference) this.appDetail.data = null  // see openUser
        this.appDetail.busy = true
        this.appStatusPick = ''
        this.appStatusReason = ''
        this.api('/admin/applications/' + reference)
          .then((res) => { this.appDetail.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.appDetail.busy = false })
      },

      setAppStatus() {
        if (!this.appStatusPick || this.appStatusReason.trim().length < 3) return
        const reference = this.appDetail.data.application.reference
        this.api('/admin/applications/' + reference + '/status', {
          method: 'PATCH',
          body: { status: this.appStatusPick, reason: this.appStatusReason.trim() },
        })
          .then((res) => {
            this.showToast(res.message || 'Updated.')
            this.appStatusPick = ''
            this.appStatusReason = ''
            this.openApplication(reference)
            this.loadNotifications()
          })
          .catch((e) => this.showToast(e.message, true))
      },

      // ── organisations ───────────────────────────────────────────────
      loadOrgs(page = 1) {
        return this.loadList(this.orgs, '/admin/organisations',
          this.orgListParams(), page)
          .then(() => {
            this.api('/admin/organisations?state=no_document&per_page=1')
              .then((res) => { this.orgNoDocCount = res.meta?.total || 0 })
              .catch(() => {})
          })
      },

      orgListParams() {
        return { query: this.orgs.q, state: this.orgs.state, duplicate_gst: this.orgs.dup, ...this.placeParams(this.orgs) }
      },

      /**
       * Asks companies without a document to upload it (app notification):
       * the ticked ones, one row ([ids]), or all in the current list.
       */
      remindOrgs(all, ids = null) {
        if (this.orgRemind.sending) return
        const pick = ids || this.orgs.picked
        const who = all
          ? (this.activeFilterCount(this.orgs) ? 'every company without a document in this list' : `all ${this.orgNoDocCount} companies without a document`)
          : (pick.length === 1 ? '1 company' : `${pick.length} companies`)
        if (!confirm(`Send a notification to ${who}, asking them to upload their company document?`)) return
        let path = '/admin/organisations/remind-documents'
        if (all) {
          const search = new URLSearchParams()
          Object.entries(this.orgListParams()).forEach(([k, v]) => {
            if (v === '' || v === false || v === null || v === undefined) return
            search.set(k, v === true ? '1' : v)
          })
          path += '?' + search.toString()
        }
        this.orgRemind.sending = true
        this.api(path, { method: 'POST', body: all ? { all: true, message: this.orgRemind.message } : { ids: pick, message: this.orgRemind.message } })
          .then((res) => {
            this.showToast(res.message || 'Sent.')
            if (!ids) this.orgs.picked = []
            this.loadOrgs(this.orgs.meta?.current_page || 1)
          })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.orgRemind.sending = false })
      },

      openOrganisation(id) {
        if (!this.canView('organisationDetail')) return
        this.go('organisationDetail', id)
        if (this.orgDetail.data?.organisation?.id !== id) this.orgDetail.data = null  // see openUser
        this.orgDetail.busy = true
        this.orgUnverifyReason = ''
        this.api('/admin/organisations/' + id)
          .then((res) => { this.orgDetail.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.orgDetail.busy = false })
      },

      verifyOrg() {
        const id = this.orgDetail.data.organisation.id
        this.api('/admin/organisations/' + id + '/verify', { method: 'POST' })
          .then((res) => { this.showToast(res.message || 'Verified.'); this.openOrganisation(id); this.loadNotifications() })
          .catch((e) => this.showToast(e.message, true))
      },

      /** Approves one waiting job from the company page, and stays there. */
      approveCompanyJob(jobId) {
        const id = this.orgDetail.data.organisation.id
        this.api('/admin/jobs/' + jobId + '/approve', { method: 'POST' })
          .then((res) => { this.showToast(res.message || 'Approved.'); this.openOrganisation(id); this.loadNotifications() })
          .catch((e) => this.showToast(e.message, true))
      },

      /** Approves every waiting job of a verified company. */
      approveAllCompanyJobs() {
        const org = this.orgDetail.data.organisation
        if (!confirm(`Approve and publish all ${this.orgDetail.data.jobs_waiting} waiting job(s) of ${org.name}?`)) return
        this.api('/admin/organisations/' + org.id + '/approve-jobs', { method: 'POST' })
          .then((res) => { this.showToast(res.message || 'Approved.'); this.openOrganisation(org.id); this.loadNotifications() })
          .catch((e) => this.showToast(e.message, true))
      },

      unverifyOrg() {
        if (this.orgUnverifyReason.trim().length < 3) return
        const id = this.orgDetail.data.organisation.id
        this.api('/admin/organisations/' + id + '/unverify', {
          method: 'POST', body: { reason: this.orgUnverifyReason.trim() },
        })
          .then((res) => {
            this.showToast(res.message || 'Verification withdrawn.')
            this.orgUnverifyReason = ''
            this.openOrganisation(id)
            this.loadNotifications()
          })
          .catch((e) => this.showToast(e.message, true))
      },

      /**
       * Whether a verification document can be shown inline as an image, or
       * only linked out to.
       *
       * Read from the stored filename first and the URL path second — the URL
       * carries a signed query string, so the extension has to be taken from
       * the path alone. Anything unrecognised is treated as a download rather
       * than guessed at: an <img> pointed at a PDF renders as a broken image,
       * which reads as "the document is missing" when it is not.
       */
      docKind(org) {
        const source = org.document_name || (org.document_url || '').split('?')[0]
        const ext = (source.match(/\.([a-z0-9]+)$/i) || [, ''])[1].toLowerCase()

        if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext)) return 'image'
        if (ext === 'pdf') return 'pdf'
        return 'other'
      },

      /** Review-checklist pill colours — pass / warn / fail. */
      checkClass(status) {
        return {
          pass: 'bg-success-bg text-success',
          warn: 'bg-warning-bg text-warning',
          fail: 'bg-danger-bg text-danger',
        }[status] || 'bg-surface-muted text-ink-secondary'
      },

      // ── subscriptions ───────────────────────────────────────────────
      loadPlans() {
        this.api('/admin/subscriptions/plans')
          .then((res) => { this.plans.data = res.data })
          .catch((e) => this.showToast(e.message, true))
      },
      loadSubs(page = 1) {
        return this.loadList(this.subs, '/admin/subscriptions',
          { audience: this.subs.audience, state: this.subs.state, ...this.placeParams(this.subs) }, page)
          .then(() => {
            // Keep an open history panel in step with the reloaded row.
            const o = this.subs.open
            if (o) this.subs.open = this.subs.data.find((r) => r.user.id === o.user.id && r.audience === o.audience) || null
          })
      },

      // Refunds the whole amount the order was paid — the price then, not
      // today's. The plan it bought ends now.
      refundOrder(order) {
        if (this.refunding) return
        if (!confirm(`Refund ${order.amount_label} for order #${order.id} (${order.plan_name})?\n\nThe money goes back to the payer and the plan this payment bought ends now.`)) return
        const reason = prompt('Reason (optional)', '') || ''
        this.refunding = order.id
        this.api(`/admin/payments/${order.id}/refund`, { method: 'POST', body: { reason } })
          .then((res) => {
            this.showToast(res.message || 'Refunded.')
            if (this.view === 'payments') this.loadPayments(this.payments.meta?.current_page || 1)
            if (this.view === 'subscriptions') this.loadSubs(this.subs.meta?.current_page || 1)
          })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.refunding = null })
      },

      // ── payments ────────────────────────────────────────────────────
      rupees(paise) {
        return '₹' + ((Number(paise) || 0) / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 })
      },

      loadPayments(page = 1) {
        const state = this.payments
        const search = new URLSearchParams()
        Object.entries({ q: state.q, status: state.status, gateway: state.gateway, audience: state.audience, ...this.placeParams(state) }).forEach(([k, v]) => { if (v) search.set(k, v) })
        search.set('page', page || 1)
        search.set('per_page', 20)
        state.busy = true
        state.error = false
        return this.api('/admin/payments?' + search.toString())
          .then((res) => { state.data = res.data; state.meta = res.meta; state.summary = res.summary || null })
          .catch((e) => { state.error = true; this.showToast(e.message, true) })
          .finally(() => { state.busy = false })
      },

      payStatusTone(status) {
        return {
          paid: 'bg-success-bg text-success',
          created: 'bg-surface-muted text-ink-secondary',
          failed: 'bg-danger-bg text-danger',
          refunded: 'bg-warning-bg text-warning',
        }[status] || 'bg-surface-muted text-ink-secondary'
      },

      loadPaySettings() {
        const ps = this.paySettings
        ps.busy = true
        ps.test = null
        this.api('/admin/payments/settings')
          .then((res) => { ps.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { ps.busy = false })
      },

      testPaySettings() {
        const ps = this.paySettings
        if (ps.testing) return
        ps.testing = true
        ps.test = null
        this.api('/admin/payments/settings/test', { method: 'POST' })
          .then((res) => { ps.test = { ok: !!res.data?.ok, message: res.message } })
          .catch((e) => { ps.test = { ok: false, message: e.message } })
          .finally(() => { ps.testing = false })
      },

      copyWebhookUrl() {
        const url = this.paySettings.data?.webhook_url
        if (!url) return
        navigator.clipboard?.writeText(url).then(() => {
          this.paySettings.copied = true
          setTimeout(() => { this.paySettings.copied = false }, 1800)
        }).catch(() => this.showToast(url))
      },

      // ── option lists ────────────────────────────────────────────────
      loadOptionLists() {
        this.optionLists.busy = true
        this.api('/admin/option-lists')
          .then((res) => { this.optionLists.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.optionLists.busy = false })
      },

      openOptionList(key) {
        if (!this.canView('optionListDetail')) return
        // A different list starts blank; the same one keeps its rows while it
        // refreshes after an edit. Without this, opening Shifts showed the
        // previous list (title and rows) until the request landed.
        if (this.optionListDetail.key !== key) this.optionListDetail.data = null
        this.optionListDetail.key = key
        this.optionListDetail.busy = true
        this.go('optionListDetail', key)
        this.api('/admin/option-lists/' + key)
          .then((res) => { this.optionListDetail.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.optionListDetail.busy = false })
      },

      addOptionItem() {
        const value = this.newOptionValue.trim()
        if (!value) return
        this.api('/admin/option-lists/' + this.optionListDetail.key + '/items',
          { method: 'POST', body: { value } })
          .then(() => {
            this.newOptionValue = ''
            this.showToast('Added.')
            this.openOptionList(this.optionListDetail.key)
          })
          .catch((e) => this.showToast(e.message, true))
      },

      updateOptionItem(item, patch) {
        this.api('/admin/option-lists/' + this.optionListDetail.key + '/items/' + item.id,
          { method: 'PATCH', body: patch })
          .then(() => this.showToast('Saved.'))
          .catch((e) => {
            this.showToast(e.message, true)
            this.openOptionList(this.optionListDetail.key)
          })
      },

      deleteOptionItem(item) {
        if (!confirm(`Delete “${item.value}”?`)) return
        this.api('/admin/option-lists/' + this.optionListDetail.key + '/items/' + item.id,
          { method: 'DELETE' })
          .then(() => { this.showToast('Removed.'); this.openOptionList(this.optionListDetail.key) })
          .catch((e) => this.showToast(e.message, true))
      },

      moveOptionItem(idx, dir) {
        const items = this.optionListDetail.data.items
        const target = idx + dir
        if (target < 0 || target >= items.length) return
        const arr = items.slice()
        ;[arr[idx], arr[target]] = [arr[target], arr[idx]]
        this.optionListDetail.data.items = arr
        this.api('/admin/option-lists/' + this.optionListDetail.key + '/reorder',
          { method: 'PUT', body: { ids: arr.map((i) => i.id) } })
          .then(() => this.showToast('Order saved.'))
          .catch((e) => {
            this.showToast(e.message, true)
            this.openOptionList(this.optionListDetail.key)
          })
      },

      resetOptionList() {
        if (!confirm('Reset this list to the shipped defaults? This removes every edit.')) return
        this.api('/admin/option-lists/' + this.optionListDetail.key + '/override', { method: 'DELETE' })
          .then(() => { this.showToast('Reverted to defaults.'); this.openOptionList(this.optionListDetail.key) })
          .catch((e) => this.showToast(e.message, true))
      },


      // ── job filters ─────────────────────────────────────────────────
      // Reference data edits the values *under* a filter; this edits the
      // filters themselves. A group is a label plus behaviour — the query
      // parameter the app sends, the list its chips come from, the column it
      // matches and how — so it gets a form rather than a text box.

      loadJobFilters() {
        this.jobFilters.busy = true
        this.api('/admin/job-filters')
          .then((res) => { this.jobFilters.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.jobFilters.busy = false })
      },

      /** Opens the form blank, or filled in from an existing group. */
      editJobFilter(group) {
        this.filterForm = group
          ? { ...group }
          : { id: null, key: '', label: '', param: '', list: 'cities', column: 'city', type: 'in' }
      },

      closeJobFilterForm() { this.filterForm = null },

      /**
       * The key and the parameter are what the app and the API agree on, and
       * both are lowercase identifiers — so they are suggested from the label
       * rather than asked for twice. Only while the field is untouched: an
       * operator who set a parameter deliberately keeps it.
       */
      suggestFilterKeys() {
        const f = this.filterForm
        if (!f || f.id) return
        const slug = (f.label || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
        if (!this.filterKeyTouched) f.key = slug
        if (!this.filterParamTouched) f.param = slug
      },

      saveJobFilter() {
        const f = this.filterForm
        if (!f) return
        const body = {
          key: f.key, label: f.label, param: f.param,
          list: f.list, column: f.column, type: f.type,
        }
        const editing = !!f.id
        this.api(editing ? '/admin/job-filters/' + f.id : '/admin/job-filters',
          { method: editing ? 'PATCH' : 'POST', body })
          .then((res) => {
            this.jobFilters.data = { ...this.jobFilters.data, groups: res.data, is_overridden: true }
            this.filterForm = null
            this.filterKeyTouched = false
            this.filterParamTouched = false
            this.showToast(editing ? 'Filter updated.' : 'Filter added.')
          })
          .catch((e) => this.showToast(e.message, true))
      },

      deleteJobFilter(group) {
        if (!confirm(`Remove the “${group.label}” filter from the app?`)) return
        this.api('/admin/job-filters/' + group.id, { method: 'DELETE' })
          .then((res) => {
            this.jobFilters.data = { ...this.jobFilters.data, groups: res.data }
            this.showToast('Removed.')
          })
          .catch((e) => this.showToast(e.message, true))
      },

      moveJobFilter(idx, dir) {
        const groups = this.jobFilters.data.groups
        const target = idx + dir
        if (target < 0 || target >= groups.length) return
        const arr = groups.slice()
        ;[arr[idx], arr[target]] = [arr[target], arr[idx]]
        this.jobFilters.data = { ...this.jobFilters.data, groups: arr }
        this.api('/admin/job-filters/order', { method: 'PUT', body: { ids: arr.map((g) => g.id) } })
          .then((res) => {
            this.jobFilters.data = { ...this.jobFilters.data, groups: res.data, is_overridden: true }
            this.showToast('Order saved.')
          })
          .catch((e) => { this.showToast(e.message, true); this.loadJobFilters() })
      },

      resetJobFilters() {
        if (!confirm('Reset the filter sheet to the shipped filters? This removes every edit.')) return
        this.api('/admin/job-filters/override', { method: 'DELETE' })
          .then((res) => {
            this.jobFilters.data = { ...this.jobFilters.data, groups: res.data, is_overridden: false }
            this.showToast('Reverted to defaults.')
          })
          .catch((e) => this.showToast(e.message, true))
      },
      // ── content ─────────────────────────────────────────────────────
      loadPages() {
        this.pages.busy = true
        this.api('/admin/content/pages')
          .then((res) => { this.pages.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.pages.busy = false })
      },

      savePage(page) {
        const body = { title: page.title, body: page.body }
        if (page.slug === 'contact') {
          const m = { ...(page.meta || {}) }
          const digits = String(m.phone || '').replace(/\D/g, '').replace(/^91(?=\d{10}$)/, '')
          if (digits.length === 10) { m.phone = '+91' + digits; m.phone_display = '+91 ' + digits.slice(0, 5) + ' ' + digits.slice(5) }
          else if (!digits) { m.phone = ''; m.phone_display = '' }
          body.meta = m
        }
        this.api('/admin/content/pages/' + page.slug,
          { method: 'PATCH', body })
          .then(() => this.showToast('Saved.'))
          .catch((e) => this.showToast(e.message, true))
      },

      loadFaqs() {
        this.faqs.busy = true
        this.api('/admin/content/faqs')
          .then((res) => { this.faqs.data = res.data })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { this.faqs.busy = false })
      },

      addFaq() {
        if (!this.newFaq.question.trim() || !this.newFaq.answer.trim()) return
        this.api('/admin/content/faqs', { method: 'POST', body: this.newFaq })
          .then(() => {
            this.newFaq = { question: '', answer: '' }
            this.addFaqOpen = false
            this.showToast('Added.')
            this.loadFaqs()
          })
          .catch((e) => this.showToast(e.message, true))
      },

      saveFaq(faq) {
        this.api('/admin/content/faqs/' + faq.id, {
          method: 'PATCH',
          body: { question: faq.question, answer: faq.answer, is_active: faq.is_active },
        })
          .then(() => this.showToast('Saved.'))
          .catch((e) => this.showToast(e.message, true))
      },

      deleteFaq(faq) {
        if (!confirm('Delete this FAQ?')) return
        this.api('/admin/content/faqs/' + faq.id, { method: 'DELETE' })
          .then(() => { this.showToast('Removed.'); this.loadFaqs() })
          .catch((e) => this.showToast(e.message, true))
      },

      moveFaq(idx, dir) {
        const arr = this.faqs.data.slice()
        const target = idx + dir
        if (target < 0 || target >= arr.length) return
        ;[arr[idx], arr[target]] = [arr[target], arr[idx]]
        this.faqs.data = arr
        this.api('/admin/content/faqs/reorder', { method: 'PUT', body: { ids: arr.map((f) => f.id) } })
          .then(() => this.showToast('Order saved.'))
          .catch((e) => { this.showToast(e.message, true); this.loadFaqs() })
      },

      // ── own profile & password ──────────────────────────────────────
      /** Re-reads the signed-in admin (role and permissions may have changed). */
      refreshProfile() {
        if (this._refreshing || !this.token) return
        this._refreshing = true
        this.api('/admin/auth/me')
          .then((res) => {
            if (!res.data.admin) return
            this.admin = res.data.admin
            localStorage.setItem(ADMIN_KEY, JSON.stringify(this.admin))
            if (!this.canView(this.view)) this.go(this.firstAllowedView())
          })
          .catch(() => {})
          .finally(() => { this._refreshing = false })
      },
      _refreshing: false,

      /** The first server message for `field` on a form, or ''. */
      fieldError(form, field) {
        return (form && form.errors && form.errors[field] && form.errors[field][0]) || ''
      },

      /** Every server message on a form except those shown beside `fields`. */
      otherErrors(form, fields) {
        const errs = (form && form.errors) || {}
        return Object.keys(errs).filter((k) => !fields.includes(k)).flatMap((k) => errs[k] || [])
      },

      openPasswordForm() {
        this.profileOpen = false
        this.pwForm = { current_password: '', password: '', password_confirmation: '', show: false, errors: {}, saving: false }
      },

      generatePasswordInto(form, confirmField = null) {
        form.password = generatePassword()
        if (confirmField) form[confirmField] = form.password
        form.show = true
      },

      savePassword() {
        const f = this.pwForm
        if (!f || f.saving) return
        f.errors = {}
        if (f.password !== f.password_confirmation) {
          f.errors = { password_confirmation: ['The two new passwords do not match.'] }
          return
        }
        f.saving = true
        this.api('/admin/auth/password', {
          method: 'POST',
          body: { current_password: f.current_password, password: f.password, password_confirmation: f.password_confirmation },
        })
          .then((res) => { this.pwForm = null; this.showToast(res.message || 'Password changed.') })
          .catch((e) => { if (e.errors) f.errors = e.errors; else this.showToast(e.message, true) })
          .finally(() => { f.saving = false })
      },

      // ── admin team & roles ──────────────────────────────────────────
      loadTeam() {
        const t = this.team
        t.busy = true
        t.error = false
        return Promise.all([this.api('/admin/team/admins'), this.api('/admin/team/roles')])
          .then(([admins, roles]) => {
            t.admins = admins.data || []
            t.roles = roles.data.roles || []
            t.sections = roles.data.sections || []
          })
          .catch((e) => { t.error = true; this.showToast(e.message, true) })
          .finally(() => { t.busy = false })
      },

      roleByKey(key) {
        return this.team.roles.find((r) => r.key === key) || null
      },

      isSelf(row) {
        return !!(this.admin && row && row.id === this.admin.id)
      },

      /** Whether a role is the fixed Super admin (or an admin row holds it). */
      isLockedRole(key) {
        const role = this.roleByKey(key)
        return role ? !!role.locked : key === 'super_admin'
      },

      /** Roles this admin may hand out: Super admin only by a super admin. */
      assignableRoles() {
        const superAdmin = !!(this.admin && this.admin.is_super_admin)
        return this.team.roles.filter((r) => superAdmin || !r.locked)
      },

      /** Non-super admins cannot edit, deactivate or delete a super admin. */
      canTouchAdmin(row) {
        if (!this.can('team.manage')) return false
        if (this.admin && this.admin.is_super_admin) return true
        return this.isSelf(row) || !this.isLockedRole(row.role)
      },

      /**
       * "Posted jobs: see, approve or reject · Audit log: see" — what a role
       * allows, in words, from the permission catalogue.
       */
      roleSummary(role) {
        const perms = role.permissions || []
        if (perms.includes('*')) return 'Everything, including the admin team and roles.'
        const parts = this.team.sections
          .map((s) => {
            const actions = (s.actions || []).filter((a) => perms.includes(a.key))
            if (!actions.length && !perms.includes(s.key + '.view')) return null
            const words = ['see'].concat(actions.map((a) => ROLE_ACTION_WORDS[a.key] || lcFirst(a.label)))
            return s.label + ': ' + words.join(', ')
          })
          .filter(Boolean)
        return parts.length ? parts.join(' · ') + '.' : 'Nothing.'
      },

      // Admins
      openAdminForm(row = null) {
        const offered = this.assignableRoles().filter((r) => !r.locked)
        const fallbackRole = (offered.find((r) => r.key === 'viewer') || offered[0] || this.assignableRoles()[0] || {}).key || ''
        this.adminForm = row
          ? { id: row.id, name: row.name, email: row.email, password: '', role: row.role, self: this.isSelf(row),
              show: false, errors: {}, saving: false }
          : { id: null, name: '', email: '', password: '', role: fallbackRole, self: false,
              show: false, errors: {}, saving: false }
      },

      saveAdmin() {
        const f = this.adminForm
        if (!f || f.saving) return
        f.errors = {}
        const body = { name: f.name.trim(), email: f.email.trim() }
        if (f.password) body.password = f.password
        if (!f.self) body.role = f.role
        f.saving = true
        this.api(f.id ? '/admin/team/admins/' + f.id : '/admin/team/admins', { method: f.id ? 'PATCH' : 'POST', body })
          .then((res) => {
            this.showToast(res.message || 'Saved.')
            if (f.self) {
              this.admin = { ...this.admin, name: body.name, email: body.email.toLowerCase() }
              localStorage.setItem(ADMIN_KEY, JSON.stringify(this.admin))
            }
            this.adminForm = null
            this.loadTeam()
          })
          .catch((e) => { if (e.errors) f.errors = e.errors; else this.showToast(e.message, true) })
          .finally(() => { f.saving = false })
      },

      toggleAdminActive(row) {
        const t = this.team
        if (t.rowBusy || this.isSelf(row)) return
        if (row.is_active && !confirm(`Deactivate ${row.name}?\n\nThey are signed out at once and cannot sign in until reactivated.`)) return
        t.rowBusy = row.id
        this.api('/admin/team/admins/' + row.id, { method: 'PATCH', body: { is_active: !row.is_active } })
          .then((res) => { this.showToast(row.is_active ? 'Admin deactivated.' : 'Admin activated.'); this.loadTeam() })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { t.rowBusy = null })
      },

      deleteAdmin(row) {
        const t = this.team
        if (t.rowBusy || this.isSelf(row)) return
        if (!confirm(`Delete ${row.name} (${row.email})?\n\nThey lose access at once. This cannot be undone.`)) return
        t.rowBusy = row.id
        this.api('/admin/team/admins/' + row.id, { method: 'DELETE' })
          .then((res) => { this.showToast(res.message || 'Admin removed.'); this.loadTeam() })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { t.rowBusy = null })
      },

      // Roles
      /**
       * Opens the role editor: a new role, a role to edit, or a role read-only
       * (Super admin, or for an admin without `team.manage`). `checked` maps
       * every permission key of the catalogue to whether it is ticked.
       */
      openRoleForm(role = null, readOnly = false) {
        const perms = role ? role.permissions || [] : ['dashboard.view']
        const all = perms.includes('*')
        const checked = {}
        this.team.sections.forEach((s) => {
          const actions = s.actions || []
          actions.forEach((a) => { checked[a.key] = all || perms.includes(a.key) })
          checked[s.key + '.view'] = all || perms.includes(s.key + '.view') || actions.some((a) => checked[a.key])
        })
        const locked = !!(role && role.locked)
        this.roleForm = {
          id: role ? role.id : null,
          key: role ? role.key : null,
          name: role ? role.name : '',
          description: role ? role.description || '' : '',
          locked,
          readOnly: readOnly || locked || !this.can('team.manage'),
          checked, errors: {}, saving: false,
        }
      },

      /** Ticking an action ticks its section's view; un-ticking view un-ticks its actions. */
      setRolePerm(section, key, on) {
        const c = this.roleForm.checked
        c[key] = on
        if (key === section.key + '.view') {
          if (!on) (section.actions || []).forEach((a) => { c[a.key] = false })
        } else if (on) {
          c[section.key + '.view'] = true
        }
      },

      /** Every permission key of a section: its view, then its actions. */
      sectionKeys(section) {
        return [section.key + '.view'].concat((section.actions || []).map((a) => a.key))
      },

      sectionAllOn(section) {
        return this.sectionKeys(section).every((k) => this.roleForm.checked[k])
      },

      setSectionAll(section, on) {
        this.sectionKeys(section).forEach((k) => { this.roleForm.checked[k] = on })
      },

      setAllRolePerms(on) {
        this.team.sections.forEach((s) => this.setSectionAll(s, on))
      },

      rolePermissions() {
        return Object.keys(this.roleForm.checked).filter((k) => this.roleForm.checked[k])
      },

      saveRole() {
        const f = this.roleForm
        if (!f || f.saving || f.readOnly) return
        f.errors = {}
        const permissions = this.rolePermissions()
        if (!permissions.length) {
          f.errors = { permissions: ['Tick at least one thing this role can see.'] }
          return
        }
        f.saving = true
        this.api(f.id ? '/admin/team/roles/' + f.id : '/admin/team/roles', {
          method: f.id ? 'PATCH' : 'POST',
          body: { name: f.name.trim(), description: f.description.trim() || null, permissions },
        })
          .then((res) => {
            this.showToast(res.message || 'Role saved.')
            this.roleForm = null
            this.loadTeam()
            // Editing the role this admin holds changes what they can do.
            if (f.key && this.admin && this.admin.role === f.key) this.refreshProfile()
          })
          .catch((e) => {
            if (e.errors) f.errors = e.errors
            else f.errors = { general: [e.message] }
          })
          .finally(() => { f.saving = false })
      },

      deleteRole(role) {
        const t = this.team
        if (t.rowBusy || role.locked || !role.id || role.admins > 0) return
        if (!confirm(`Delete the role “${role.name}”? This cannot be undone.`)) return
        t.rowBusy = 'role-' + role.id
        this.api('/admin/team/roles/' + role.id, { method: 'DELETE' })
          .then((res) => { this.showToast(res.message || 'Role removed.'); this.loadTeam() })
          .catch((e) => this.showToast(e.message, true))
          .finally(() => { t.rowBusy = null })
      },

      // ── notifications ───────────────────────────────────────────────
      /**
       * The event feed, and the numbers the sidebar badges read.
       *
       * Failures are swallowed: this also runs on sign-in purely to populate
       * the badge, and a dropped request there should cost a count, not put an
       * error in front of an operator who asked for the dashboard.
       */
      loadNotifications(page = 1, { quiet = false } = {}) {
        // `quiet` is for the background poll: flipping `busy` there would dim
        // the page under an operator who did not ask for anything.
        // The feed (and every badge it feeds) belongs to Activity & alerts.
        if (!this.can('activity.view')) return Promise.resolve()
        if (!quiet) this.notifications.busy = true

        return this.api(`/admin/notifications?page=${page}&per_page=30`)
          .then((res) => {
            const rows = res.data || []

            // Diffed before the assignment, against ids rather than a count:
            // an employer getting verified while a job is posted leaves the
            // total unchanged and would hide both.
            if (page === 1) this._announce(rows)

            this.notifications.data = rows
            this.notifications.meta = res.meta
            this.notifications.delivery = res.delivery
            this.notifications.windowDays = res.window_days
            this.actionTotal = res.action_total || 0
            this.openWork = res.open || {}
          })
          .catch(() => { /* leave the last known counts in place */ })
          .finally(() => { if (!quiet) this.notifications.busy = false })
      },

      // ── desktop alerts ──────────────────────────────────────────────
      //
      // The panel is a page, not an app, so there is no OS-level push to
      // receive. What there is: while a tab is open it can poll and raise a
      // real system notification, which is what an operator with the panel
      // open in another window actually needs.
      //
      // Deliberately not silent-failing into nothing: `alertsState` drives a
      // control in the top bar, so "notifications are off" is visible rather
      // than something an operator assumes is working.

      /** 'unsupported' | 'default' | 'granted' | 'denied' */
      get alertsState() {
        if (typeof Notification === 'undefined') return 'unsupported'
        return Notification.permission
      },

      /**
       * Asks the browser for permission.
       *
       * Must be called from a click: browsers ignore (and Chrome penalises) a
       * permission prompt raised on page load, so this is wired to a button
       * rather than to `init`.
       */
      async enableDesktopAlerts() {
        if (typeof Notification === 'undefined') return
        try {
          await Notification.requestPermission()
          // `Notification.permission` is not reactive, so nudge Alpine.
          this.alertsTick++
        } catch (e) {
          /* a refusal is an answer, not an error */
        }
      },

      /** Bumped purely to re-render the top bar after a permission change. */
      alertsTick: 0,

      /** Ids already seen, so a poll only announces what actually arrived. */
      _seen: null,

      /**
       * Raises a system notification for rows that were not in the last poll.
       *
       * The first pass only records what is already there. Announcing on the
       * first load would fire a burst of notifications for a backlog the
       * operator has very likely already dealt with — which is how people learn
       * to dismiss these without reading them.
       */
      _announce(rows) {
        const ids = rows.map((r) => r.id)

        if (this._seen === null) {
          this._seen = new Set(ids)
          return
        }

        const fresh = rows.filter((r) => !this._seen.has(r.id))
        ids.forEach((id) => this._seen.add(id))

        if (fresh.length === 0) return
        if (this.alertsState !== 'granted') return

        // Three at most, then one line for the rest. A dozen at once is a
        // notification centre nobody reads to the bottom of.
        fresh.slice(0, 3).forEach((row) => this._systemNotify(row))

        if (fresh.length > 3) {
          this._systemNotify({
            id: 'more-' + Date.now(),
            title: `${fresh.length - 3} more updates`,
            detail: 'Open Notifications to see everything.',
            link: { view: 'notifications' },
          })
        }
      },

      _systemNotify(row) {
        try {
          const note = new Notification(row.title, {
            body: row.detail || '',
            // Keyed per row so the OS replaces rather than stacks a repeat.
            tag: 'inthes-admin-' + row.id,
            icon: '/brand/inthes-mark.png',
          })

          note.onclick = () => {
            window.focus()
            this.openNotification(row)
            note.close()
          }
        } catch (e) {
          /* the OS can refuse; the in-panel badge still updated */
        }
      },

      /**
       * Background poll, started once a session exists.
       *
       * Kept running while the tab is hidden on purpose — that is exactly when
       * a system notification is worth anything. The interval is slack because
       * the feed is derived from three table reads and nothing here is urgent
       * to the second.
       */
      _startPolling() {
        // The browser only shows a permission prompt from a click: the first
        // one anywhere in the panel asks, so alerts are not left off because
        // nobody found the switch inside the bell.
        if (!this._askOnClick && this.alertsState === 'default') {
          this._askOnClick = true
          document.addEventListener('click', () => {
            if (this.alertsState === 'default') this.enableDesktopAlerts()
          }, { once: true, capture: true })
        }
        clearInterval(this._poll)
        this._poll = setInterval(() => {
          if (!this.token) return
          this.loadNotifications(1, { quiet: true })
        }, 45000)
      },

      _poll: null,
      _askOnClick: false,
    }
  }

  document.addEventListener('alpine:init', () => {
    Alpine.data('adminApp', adminApp)
  })
})()
