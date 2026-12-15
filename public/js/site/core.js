/**
 * The website's signed-in layer, shared by every page.
 *
 * The site is server-rendered (indexable) and a visitor can do everything
 * the app does without leaving it: sign in from a popup, apply, keep a
 * profile, post jobs, chat. Everything signed-in goes through `/api/v1` — the
 * same endpoints the app calls — with a Sanctum bearer token kept in
 * localStorage, so every rule (Smart Apply's gate, ownership, approvals,
 * plans) lives in exactly one place.
 *
 * What lives here
 * ---------------
 *  window.Inthes            — api(), upload(), qs(), signIn(), signOut(),
 *                             toast(), confirm(), pay(), confirmOrder(),
 *                             opt(), citiesOf(), loadMe(), helpers (fmt*)
 *  Alpine.store('auth')     — token, user, me (candidate profile), ready,
 *                             signedIn, and the sign-in popup's state
 *  Alpine.store('ui')       — toast, confirm dialog, payment sheet
 *  Alpine.store('opts')     — GET /config/options, loaded once per page
 *
 * Page scripts register their own `Alpine.data(...)` on `alpine:init` and
 * read these stores (`$store.auth.me`) or call `Inthes.*`.
 *
 * Events on window: `inthes:ready` (session restored, `me` loaded or not),
 * `inthes:signed-in`, `inthes:signed-out`.
 */
;(function () {
  // The WhatsApp logo. The shared lucide set (admin/icons.php) has no brand
  // glyphs — its `whatsapp` is a plain chat bubble that reads as SMS.
  if (window.ICONS) {
    window.ICONS.whatsapp = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>'
  }

  const API = '/api/v1'
  const TOKEN_KEY = 'inthes.token'
  const USER_KEY = 'inthes.user'

  const store = {
    get(k) { try { return localStorage.getItem(k) } catch (e) { return null } },
    set(k, v) { try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, v) } catch (e) { /* private mode */ } },
  }

  // ── formatting ──────────────────────────────────────────────────────
  const fmtNumber = (v) => Number(v ?? 0).toLocaleString('en-IN')
  const rupees = (paise) => '₹' + Math.round(Number(paise || 0) / 100).toLocaleString('en-IN')

  function timeAgo(iso) {
    if (!iso) return ''
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return ''
    const s = Math.floor((Date.now() - d.getTime()) / 1000)
    if (s < 60) return 'just now'
    const m = Math.floor(s / 60)
    if (m < 60) return `${m}m ago`
    const h = Math.floor(m / 60)
    if (h < 24) return `${h}h ago`
    const days = Math.floor(h / 24)
    if (days === 1) return 'yesterday'
    if (days < 30) return `${days}d ago`
    return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' })
  }

  function fmtDate(iso, withTime = false) {
    if (!iso) return ''
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return iso
    const o = { day: 'numeric', month: 'short', year: 'numeric' }
    if (withTime) Object.assign(o, { hour: 'numeric', minute: '2-digit' })
    return d.toLocaleString('en-IN', o)
  }

  /**
   * Two letters for an avatar. Words without a letter are skipped, so a phone
   * number never becomes "81" — callers show a person icon when this is ''.
   */
  function initials(name) {
    const p = String(name ?? '').trim().split(/\s+/).filter((w) => /\p{L}/u.test(w)).map((w) => w.replace(/[^\p{L}]/gu, ''))
    if (!p.length) return ''
    if (p.length === 1) return p[0].slice(0, 2).toUpperCase()
    return (p[0][0] + p[1][0]).toUpperCase()
  }

  const clone = (v) => JSON.parse(JSON.stringify(v ?? null))

  /** A query string with PHP-style arrays: `shift[]=Day&shift[]=Night`. */
  function qs(params) {
    const out = []
    for (const [k, v] of Object.entries(params || {})) {
      if (v === null || v === undefined || v === '') continue
      if (Array.isArray(v)) v.forEach((x) => out.push(encodeURIComponent(k + '[]') + '=' + encodeURIComponent(x)))
      else out.push(encodeURIComponent(k) + '=' + encodeURIComponent(v))
    }
    return out.length ? '?' + out.join('&') : ''
  }

  const $auth = () => window.Alpine.store('auth')
  const $ui = () => window.Alpine.store('ui')
  const $opts = () => window.Alpine.store('opts')

  // ── account roles ───────────────────────────────────────────────────
  /**
   * One account, one job. A job seeker account (`candidate`) applies for
   * jobs; an employer account (`recruiter`) posts them. The same mobile
   * number may hold one of each, but they are separate accounts with their
   * own OTP sign-in — a session is always exactly one of them.
   */
  const ROLE_LABEL = { candidate: 'Job seeker account', recruiter: 'Employer account' }
  const AUDIENCE_ROLE = { jobSeeker: 'candidate', recruiter: 'recruiter' }
  const onEmployerArea = () => /^\/employer(\/|$)/.test(location.pathname)
  const onAccountArea = () => /^\/account(\/|$)/.test(location.pathname)
  /** Pages under /account that any signed-in account may open ([data-any-role-page]). */
  const anyRolePage = () => !!document.querySelector('[data-any-role-page]')

  /** The kind of account `path` needs, or '' when either may call it. */
  function roleFor(path, opts = {}) {
    const [p, query] = String(path).split('?')
    if (/^\/recruiter(\/|$)/.test(p)) return 'recruiter'
    if (/^\/candidate(\/|$)/.test(p) || /^\/applications(\/|$)/.test(p)) return 'candidate'
    // The inbox is read as one end of the thread: `as=recruiter` is the employer's.
    if (p === '/conversations') {
      const as = new URLSearchParams(query || '').get('as')
      if (as === 'recruiter' || as === 'candidate') return as
    }
    const method = (opts.method || 'GET').toUpperCase()
    const body = opts.body && !(opts.body instanceof FormData) ? opts.body : {}
    let audience = ''
    if (p === '/notifications' || p === '/notifications/read') {
      audience = new URLSearchParams(query || '').get('audience') || body.audience || ''
    } else if ((p === '/subscription' || p === '/payments/orders') && method === 'POST') {
      audience = body.audience || ''
    }
    return AUDIENCE_ROLE[audience] || ''
  }

  /** The error a wrong-account call throws — after opening the switch dialog. */
  function wrongRole(needs, message) {
    openSwitch(needs)
    const err = new Error(message || (needs === 'recruiter'
      ? 'Posting jobs needs an employer account.'
      : 'Applying for jobs needs a job seeker account.'))
    err.status = 403
    err.code = 'wrong_account_role'
    err.requiredRole = needs
    err.errors = {}
    return err
  }

  /**
   * "Posting jobs needs an employer account…" — the switch dialog
   * (site/partials/overlays). Continue signs this session out and opens
   * sign-in fixed to the other role; `next` is where to carry on afterwards.
   */
  function openSwitch(role, next = '') {
    const sw = $ui().roleSwitch
    if (sw.open && sw.role === role) { if (next) sw.next = next; return }
    Object.assign(sw, { open: true, role, next: next || '', at: Date.now() })
  }

  function cancelSwitch() {
    const sw = $ui().roleSwitch
    // The click that opened it must not also count as a click outside it.
    if (Date.now() - (sw.at || 0) < 350) return
    sw.open = false
    sw.next = ''
    // A page that belongs to the other kind of account has nothing to show
    // this one — back to this account's own home.
    const role = $auth().role
    if (role === 'candidate' && onEmployerArea()) location.href = '/account'
    else if (role === 'recruiter' && onAccountArea() && !anyRolePage()) location.href = '/employer'
  }

  function continueSwitch() {
    const sw = $ui().roleSwitch
    const { role, next } = sw
    const phone = $auth().phone
    sw.open = false
    sw.next = ''
    signOut({ quiet: true })
    signIn('', { role, lock: true, next, switching: true, phone })
  }

  /**
   * Resolves true when the session is (or becomes) the `role` kind of
   * account. Signed out → sign-in fixed to that role, then carry on in
   * place. Signed in as the other kind → the switch dialog, and false.
   */
  async function requireRole(role, { reason = '', next = '' } = {}) {
    const a = $auth()
    if (!a.token) return signIn(reason, { role, lock: true })
    if (!a.role) await inferRole()
    if (a.role === role) return true
    openSwitch(role, next)
    return false
  }

  /**
   * Sessions stored before the role was: ask a job-seeker-only endpoint. A
   * 403 `wrong_account_role` means this is an employer account.
   */
  async function inferRole() {
    const a = $auth()
    if (!a.token || a.role) return a.role
    try {
      const res = await fetch(API + '/candidate/profile', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + a.token } })
      let json = null
      try { json = await res.json() } catch (e) { /* empty body */ }
      if (res.ok) { setRole('candidate'); a.me = json?.data || null }
      else if (res.status === 403 && json?.code === 'wrong_account_role') setRole('recruiter')
    } catch (e) { /* offline — leave it unknown */ }
    return a.role
  }

  function setRole(role) {
    const a = $auth()
    a.user = Object.assign({}, a.user || {}, { role })
    store.set(USER_KEY, JSON.stringify(a.user))
  }

  // ── API ─────────────────────────────────────────────────────────────
  async function refreshToken() {
    try {
      const res = await fetch(API + '/auth/refresh', {
        method: 'POST',
        headers: { Accept: 'application/json', Authorization: 'Bearer ' + $auth().token },
      })
      if (!res.ok) return false
      const json = await res.json()
      if (!json?.data?.token) return false
      $auth().token = json.data.token
      store.set(TOKEN_KEY, json.data.token)
      return true
    } catch (e) { return false }
  }

  /**
   * fetch over `/api/v1`: JSON in and out, `FormData` passed through. A 401
   * gets one token refresh and a retry (as the app does) before the session
   * is dropped. Errors carry `.status` and `.errors` (field → messages).
   */
  async function api(path, opts = {}, _retried = false) {
    const headers = Object.assign({ Accept: 'application/json', 'X-Client-Platform': 'web' }, opts.headers || {})
    let body = opts.body
    if (body !== undefined && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json'
      body = JSON.stringify(body)
    }
    const token = $auth().token
    if (token) headers.Authorization = 'Bearer ' + token

    // One account, one job: a call that belongs to the other kind of account
    // is not sent at all — the switch dialog explains instead of a dead 403.
    const needs = token ? roleFor(path, opts) : ''
    const mine = $auth().role
    if (needs && mine && needs !== mine) throw wrongRole(needs)

    let res
    try {
      res = await fetch(API + path, { method: opts.method || 'GET', headers, body })
    } catch (e) {
      throw new Error('No internet connection. Check your network and try again.')
    }
    let json = null
    try { json = await res.json() } catch (e) { /* empty body */ }

    if (res.status === 401 && token && !path.startsWith('/auth/')) {
      if (!_retried && await refreshToken()) return api(path, opts, true)
      signOut({ expired: true })
      throw new Error('Your session expired — please sign in again.')
    }
    // The server's own check (e.g. a session whose role is not known yet).
    if (res.status === 403 && json && json.code === 'wrong_account_role') {
      throw wrongRole(json.required_role === 'recruiter' ? 'recruiter' : 'candidate', json.message)
    }
    if (!res.ok) {
      const err = new Error(
        (json && json.message) ||
        (json && json.errors ? Object.values(json.errors).flat().join(' ') : null) ||
        'Something went wrong. Please try again.',
      )
      err.status = res.status
      err.errors = (json && json.errors) || {}
      throw err
    }
    return json || {}
  }

  /** Multipart upload with the field name the API expects (`file`). */
  function upload(path, file, extra = {}) {
    const fd = new FormData()
    fd.append('file', file)
    for (const [k, v] of Object.entries(extra)) fd.append(k, v)
    return api(path, { method: 'POST', body: fd })
  }

  /**
   * The signed-in account's own profile: the candidate profile into `me` for
   * a job seeker, the contact card into `employer` for an employer (whose
   * `me` stays null — job seeker screens never read an employer's data).
   */
  async function loadMe() {
    const a = $auth()
    if (!a.role) await inferRole()
    if (a.role === 'recruiter') {
      try { a.employer = (await api('/recruiter/profile')).data || null } catch (e) { a.employer = null }
      a.me = null
      return null
    }
    const res = await api('/candidate/profile')
    a.me = res.data || null
    return a.me
  }

  // ── sign in ─────────────────────────────────────────────────────────
  let pendingSignIn = null

  /**
   * Open the sign-in popup. Resolves `true` once signed in (immediately if
   * already), `false` if the visitor closes it — so a caller can carry on
   * with what it was doing in place:
   *
   *   if (!(await Inthes.signIn('to apply for this job'))) return
   */
  /*
   * `opts.role` is the kind of account (default: employer on /employer pages,
   * job seeker elsewhere); `lock` fixes it, hiding the picker; `next` is
   * where to go once signed in. Already signed in as the other kind with a
   * locked role → the switch dialog instead, and false.
   */
  function signIn(reason = '', opts = {}) {
    const a = $auth()
    if (a.token) {
      if (opts.role && opts.lock) return requireRole(opts.role, { reason, next: opts.next })
      return Promise.resolve(true)
    }
    if (pendingSignIn) pendingSignIn.resolve(false)
    const role = opts.role || (onEmployerArea() ? 'recruiter' : 'candidate')
    // The app's Welcome screen (Need a Job / Post a Job) comes first, unless
    // the action already decided which side this is.
    const canWelcome = !opts.lock && !opts.switching && !reason
    return new Promise((resolve) => {
      pendingSignIn = { resolve }
      Object.assign(a.modal, {
        open: true, stage: canWelcome ? 'welcome' : 'phone', otp: '', error: '', reason, busy: false,
        role, lockRole: !!opts.lock, next: opts.next || '', switching: !!opts.switching, canWelcome,
      })
      if (opts.phone) a.modal.phone = opts.phone
    })
  }

  /** The sign-in popup's "Job seeker / Employer" picker. */
  function pickRole(role) {
    const m = $auth().modal
    if (m.lockRole || m.busy || m.stage !== 'phone') return
    m.role = role
    m.error = ''
  }

  /** Welcome's "Need a Job" / "Post a Job" — on to the mobile number for that side. */
  function startAs(role) {
    const m = $auth().modal
    m.role = role
    m.error = ''
    m.stage = 'phone'
  }

  function backToWelcome() {
    const m = $auth().modal
    if (!m.canWelcome || m.busy) return
    m.error = ''
    m.stage = 'welcome'
  }

  function closeSignIn() {
    $auth().modal.open = false
    if (pendingSignIn) { pendingSignIn.resolve(false); pendingSignIn = null }
  }

  /**
   * Puts the cursor in the code box, so the code can be typed (or pasted)
   * straight away. Retried: the box is still fading in on the first try,
   * and a hidden input cannot take focus.
   */
  function focusOtp() {
    ;[30, 150, 350, 700].forEach((ms) => setTimeout(() => {
      const el = document.querySelector('[data-otp-input]')
      if (el && document.activeElement !== el && el.offsetParent !== null) {
        el.focus({ preventScroll: true })
        try { el.setSelectionRange(el.value.length, el.value.length) } catch (e) { /* type=text only */ }
      }
    }, ms))
  }

  async function sendOtp() {
    const m = $auth().modal
    if (m.busy) return
    const phone = m.phone.trim()
    if (!phone) { m.error = 'Mobile number is required'; return }
    if (!/^[6-9]\d{9}$/.test(phone)) { m.error = 'Enter a valid 10-digit number'; return }
    m.busy = true
    m.error = ''
    try {
      const res = await api('/auth/otp/send', { method: 'POST', body: { phone, role: m.role } })
      m.verificationId = res.data.verification_id
      // Local/dev servers echo the code (OTP_EXPOSE_CODE) — prefill it there.
      m.otp = res.data.code ? String(res.data.code) : ''
      m.stage = 'otp'
      focusOtp()
      m.resendIn = 24
      clearInterval(m._timer)
      m._timer = setInterval(() => { m.resendIn -= 1; if (m.resendIn <= 0) clearInterval(m._timer) }, 1000)
    } catch (e) { m.error = e.message }
    m.busy = false
  }

  async function verifyOtp() {
    const a = $auth()
    const m = a.modal
    const otp = m.otp.replace(/\D/g, '')
    if (otp.length !== 6) return
    // A code typed while an earlier one is still being checked (a wrong code
    // on a slow connection, then the right one straight after) is kept and
    // checked as soon as that request answers — never dropped.
    if (m.busy) return
    m.busy = true
    m.error = ''
    try {
      const res = await api('/auth/otp/verify', {
        method: 'POST',
        body: { phone: m.phone.trim(), otp, verification_id: m.verificationId, role: m.role },
      })
      a.token = res.data.token
      a.user = Object.assign({}, res.data.user, { role: res.data.user?.role || m.role })
      store.set(TOKEN_KEY, a.token)
      store.set(USER_KEY, JSON.stringify(a.user))
      const isNew = !!res.data.user?.is_new_user
      const dest = afterSignIn(a.user.role, isNew, m)
      if (dest) {
        // Somewhere else to be (a new employer's setup, the right area):
        // go there rather than carry on with what this page was doing.
        if (pendingSignIn) { pendingSignIn.resolve(false); pendingSignIn = null }
        location.href = dest
        return
      }
      try { await loadMe() } catch (e) { /* the page will retry */ }
      m.open = false
      m.otp = ''
      clearInterval(m._timer)
      window.dispatchEvent(new CustomEvent('inthes:signed-in', { detail: { isNew, role: a.user.role } }))
      toast('Signed in')
      if (pendingSignIn) { pendingSignIn.resolve(true); pendingSignIn = null }
    } catch (e) {
      // Clear the boxes only if they still hold the code that failed: a new
      // code typed meanwhile is the one to check next, not one to wipe.
      const current = m.otp.replace(/\D/g, '')
      if (current === otp) { m.error = e.message; m.otp = ''; focusOtp() }
      else if (current.length !== 6) { m.error = e.message; focusOtp() }
    }
    m.busy = false
    const next = m.otp.replace(/\D/g, '')
    if (m.open && m.stage === 'otp' && next.length === 6 && next !== otp) {
      verifyOtp()
    }
  }

  /** Where to go after signing in, or '' to stay and carry on in place. */
  function afterSignIn(role, isNew, m) {
    const here = location.pathname + location.search
    const safe = (u) => (typeof u === 'string' && u.startsWith('/') && !u.startsWith('//') ? u : '')
    const next = safe(m.next)
    let dest = ''
    if (role === 'recruiter') {
      // A first-time employer sets up their contact details, then the dashboard.
      if (isNew) dest = '/employer/settings?welcome=1'
      else if (next) dest = next
      else if (onAccountArea()) dest = '/employer'
    } else {
      // A first-time job seeker creates their profile first, as in the app
      // (Create profile), then carries on — e.g. the job they wanted.
      // Signing in mid-action (Apply, Save) stays put instead: Quick Apply
      // asks for just what that job needs, like the app's gated profile.
      if (isNew && (m.switching || !m.reason)) dest = '/account/setup' + (next ? '?next=' + encodeURIComponent(next) : '')
      else if (next) dest = next
      else if (onEmployerArea()) dest = '/account'
    }
    return dest && dest !== here ? dest : ''
  }

  function signOut({ expired = false, quiet = false } = {}) {
    const a = $auth()
    if (a.token && !expired) api('/auth/logout', { method: 'POST' }).catch(() => {})
    a.token = ''
    a.user = null
    a.me = null
    a.employer = null
    store.set(TOKEN_KEY, null)
    store.set(USER_KEY, null)
    window.dispatchEvent(new CustomEvent('inthes:signed-out', { detail: { expired, quiet } }))
    if (expired) { toast('Your session expired — please sign in again.', true); signIn() }
  }

  async function confirmSignOut() {
    if (await confirm({ title: 'Sign out?', message: 'You will need your mobile number to sign in again.', ok: 'Sign out', danger: true })) {
      signOut()
      // Signed-in-only pages have nothing to show a visitor; the home page does.
      if (document.body.dataset.requiresAuth) location.href = '/'
    }
  }

  // ── feedback ────────────────────────────────────────────────────────
  let toastTimer = null
  function toast(message, isError = false) {
    if (!message) return
    const u = $ui()
    // The switch dialog already says why; a red toast under it is noise.
    if (isError && u.roleSwitch.open) return
    u.toast = message
    u.toastError = isError
    clearTimeout(toastTimer)
    toastTimer = setTimeout(() => { u.toast = '' }, 4000)
  }

  /** Confirm dialog. Resolves true/false. */
  function confirm({ title = 'Are you sure?', message = '', ok = 'OK', cancel = 'Cancel', danger = false } = {}) {
    return new Promise((resolve) => {
      Object.assign($ui().confirm, { open: true, title, message, ok, cancel, danger })
      $ui()._confirmResolve = resolve
    })
  }

  // ── camera ──────────────────────────────────────────────────────────
  /**
   * "Take photo". Resolves with a JPEG File, or null when cancelled.
   *
   * Opens the camera inside the page (preview, Capture, Retake, Use photo)
   * on every device whose browser has the camera API — phones included.
   * Leaving a phone to `<input capture>` was not enough: Chrome on Android
   * ignores `capture` unless `accept` is the generic `image/*`, and in-app
   * browsers (WhatsApp, Instagram) ignore it altogether, so "Take photo"
   * opened the gallery / file picker instead of the camera.
   *
   * Only a browser with no camera API (or a page not on https) falls back to
   * the picker, which then asks for the camera where it can.
   */
  function takePhoto({ facing = 'user' } = {}) {
    const canStream = window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia
    if (!canStream) return pickWithCamera(facing)

    const c = $ui().camera
    return new Promise((resolve) => {
      Object.assign(c, { open: true, error: '', shot: '', starting: true, facing })
      $ui()._cameraResolve = resolve
      startCamera(facing)
    })
  }

  /**
   * The browser's own picker, asking for the camera where it can. `image/*`
   * (not `image/jpeg,image/png`) because that is what makes Chrome on
   * Android honour `capture` and open the camera rather than the gallery.
   * Attached to the page while open: Safari ignores a click on a detached
   * input.
   */
  function pickWithCamera(facing) {
    return new Promise((resolve) => {
      const input = document.createElement('input')
      input.type = 'file'
      input.accept = 'image/*'
      input.setAttribute('capture', facing)
      input.style.display = 'none'
      document.body.appendChild(input)
      const done = (file) => { input.remove(); resolve(file) }
      input.addEventListener('change', () => done((input.files && input.files[0]) || null), { once: true })
      input.addEventListener('cancel', () => done(null), { once: true })
      input.click()
    })
  }

  /**
   * From the camera dialog when the camera could not start (blocked, none
   * found): closes it and opens the picker instead, resolving the same
   * takePhoto() promise with whatever is picked.
   */
  async function cameraFallback() {
    const u = $ui()
    const facing = u.camera.facing || 'user'
    const r = u._cameraResolve
    u._cameraResolve = null
    stopCamera()
    retakeCamera()
    Object.assign(u.camera, { open: false, error: '' })
    const file = await pickWithCamera(facing)
    if (r) r(file)
  }

  let cameraStream = null
  let cameraBlob = null
  const cameraVideo = () => document.getElementById('inthes-camera-video')

  async function startCamera(facing) {
    const c = $ui().camera
    try {
      cameraStream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: facing, width: { ideal: 1280 }, height: { ideal: 960 } },
        audio: false,
      })
      // Closed while the browser was still asking for permission.
      if (!c.open) { stopCamera(); return }
      const video = cameraVideo()
      video.srcObject = cameraStream
      await video.play()
    } catch (e) {
      c.error = e && e.name === 'NotAllowedError'
        ? 'Camera access was blocked. Allow the camera for this site in your browser, or choose a photo instead.'
        : e && (e.name === 'NotFoundError' || e.name === 'OverconstrainedError')
          ? 'No camera was found on this device. Choose a photo instead.'
          : 'The camera could not be started. Choose a photo instead.'
    } finally {
      c.starting = false
    }
  }

  function stopCamera() {
    if (cameraStream) cameraStream.getTracks().forEach((t) => t.stop())
    cameraStream = null
    const video = cameraVideo()
    if (video) video.srcObject = null
  }

  /** Freezes the current frame — at most 1024px, well under the 3 MB limit. */
  function captureCamera() {
    const video = cameraVideo()
    if (!video || !video.videoWidth) return
    const scale = Math.min(1, 1024 / Math.max(video.videoWidth, video.videoHeight))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(video.videoWidth * scale)
    canvas.height = Math.round(video.videoHeight * scale)
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height)
    canvas.toBlob((blob) => {
      if (!blob) return
      cameraBlob = blob
      $ui().camera.shot = URL.createObjectURL(blob)
    }, 'image/jpeg', 0.9)
  }

  function retakeCamera() {
    const c = $ui().camera
    if (c.shot) URL.revokeObjectURL(c.shot)
    cameraBlob = null
    c.shot = ''
  }

  /** Closes the dialog; `use` hands the captured frame back as a File. */
  function closeCamera(use) {
    const u = $ui()
    const file = use && cameraBlob ? new File([cameraBlob], 'photo.jpg', { type: 'image/jpeg' }) : null
    stopCamera()
    retakeCamera()
    Object.assign(u.camera, { open: false, error: '' })
    const r = u._cameraResolve
    u._cameraResolve = null
    if (r) r(file)
  }

  // ── intro video recorder ────────────────────────────────────────────
  /**
   * "Record intro video". Resolves with an MP4 File, or null when cancelled.
   *
   * Records in the page with the camera and microphone (preview, Start,
   * a 60-second count, Retake, Use video) — `<input capture>` opened the
   * file picker on a computer and in many phone browsers instead of the
   * camera. MP4 only, because that is what the server and the app's player
   * take; a browser that cannot record MP4 (Firefox) falls back to the
   * picker, which asks for the camera where it can.
   */
  const REC_TYPES = ['video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4;codecs=avc1', 'video/mp4']
  function recType() {
    if (!window.MediaRecorder || !MediaRecorder.isTypeSupported) return ''
    return REC_TYPES.find((t) => MediaRecorder.isTypeSupported(t)) || ''
  }

  function recordVideo({ facing = 'user', maxSeconds = 60 } = {}) {
    const canStream = window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia
    if (!canStream || !recType()) return pickVideoWithCamera(facing)
    const r = $ui().rec
    return new Promise((resolve) => {
      Object.assign(r, { open: true, error: '', clip: '', starting: true, recording: false, elapsed: 0, max: maxSeconds, facing })
      $ui()._recResolve = resolve
      startRecPreview(facing)
    })
  }

  function pickVideoWithCamera(facing) {
    return new Promise((resolve) => {
      const input = document.createElement('input')
      input.type = 'file'
      input.accept = 'video/*'
      input.setAttribute('capture', facing)
      input.style.display = 'none'
      document.body.appendChild(input)
      const done = (file) => { input.remove(); resolve(file) }
      input.addEventListener('change', () => done((input.files && input.files[0]) || null), { once: true })
      input.addEventListener('cancel', () => done(null), { once: true })
      input.click()
    })
  }

  let recStream = null
  let recorder = null
  let recChunks = []
  let recBlob = null
  let recTimer = null
  const recVideo = () => document.getElementById('inthes-rec-video')

  async function startRecPreview(facing) {
    const r = $ui().rec
    try {
      recStream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: facing, width: { ideal: 1280 }, height: { ideal: 720 } },
        audio: true,
      })
      if (!r.open) { stopRecStream(); return }
      const v = recVideo()
      v.srcObject = recStream
      v.muted = true
      await v.play()
    } catch (e) {
      r.error = e && e.name === 'NotAllowedError'
        ? 'Camera or microphone access was blocked. Allow both for this site in your browser, or choose a video instead.'
        : e && (e.name === 'NotFoundError' || e.name === 'OverconstrainedError')
          ? 'No camera or microphone was found on this device. Choose a video instead.'
          : 'The camera could not be started. Choose a video instead.'
    } finally {
      r.starting = false
    }
  }

  function startRecording() {
    const r = $ui().rec
    if (!recStream || r.recording) return
    recChunks = []
    recorder = new MediaRecorder(recStream, { mimeType: recType(), videoBitsPerSecond: 2500000 })
    recorder.ondataavailable = (e) => { if (e.data && e.data.size) recChunks.push(e.data) }
    recorder.onstop = () => {
      recBlob = new Blob(recChunks, { type: 'video/mp4' })
      r.clip = URL.createObjectURL(recBlob)
      r.recording = false
    }
    recorder.start(1000)
    r.recording = true
    r.elapsed = 0
    clearInterval(recTimer)
    recTimer = setInterval(() => {
      r.elapsed += 1
      // The cap is the server's: stop on time rather than fail on upload.
      if (r.elapsed >= r.max) stopRecording()
    }, 1000)
  }

  function stopRecording() {
    clearInterval(recTimer)
    if (recorder && recorder.state !== 'inactive') recorder.stop()
  }

  function retakeRecording() {
    const r = $ui().rec
    if (r.clip) URL.revokeObjectURL(r.clip)
    r.clip = ''
    r.elapsed = 0
    recBlob = null
  }

  function stopRecStream() {
    clearInterval(recTimer)
    if (recorder && recorder.state !== 'inactive') { recorder.onstop = null; recorder.stop() }
    recorder = null
    if (recStream) recStream.getTracks().forEach((t) => t.stop())
    recStream = null
    const v = recVideo()
    if (v) v.srcObject = null
  }

  /** Closes the recorder; `use` hands the recording back as an MP4 File. */
  function closeRecorder(use) {
    const u = $ui()
    const file = use && recBlob ? new File([recBlob], 'intro-video.mp4', { type: 'video/mp4' }) : null
    stopRecStream()
    retakeRecording()
    Object.assign(u.rec, { open: false, error: '', recording: false })
    const res = u._recResolve
    u._recResolve = null
    if (res) res(file)
  }

  /** From the recorder when the camera could not start: the picker instead. */
  async function recorderFallback() {
    const u = $ui()
    const facing = u.rec.facing || 'user'
    const res = u._recResolve
    u._recResolve = null
    stopRecStream()
    retakeRecording()
    Object.assign(u.rec, { open: false, error: '' })
    const file = await pickVideoWithCamera(facing)
    if (res) res(file)
  }

  // ── payments ────────────────────────────────────────────────────────
  /** Plans and purchases open Razorpay directly — no method sheet first. */
  const DIRECT_TO_GATEWAY = true
  /**
   * The payment-method sheet. Resolves with `upi` | `card` | `netbanking`, or
   * null when cancelled. Then open the order the caller needs and settle it
   * with `confirmOrder(id)`.
   */
  async function pay(amountLabel) {
    // Straight to Razorpay: the payer picks UPI / card / net banking in its
    // own window, so our method sheet is skipped. The order API still takes
    // a method; Razorpay ignores it (nothing is prefilled).
    if (DIRECT_TO_GATEWAY) return 'upi'
    const p = $ui().pay
    if (!p.methods.length) {
      try {
        const res = await api('/payments/methods')
        p.methods = (res.data?.methods || res.data || []).map((m) => ({ key: m.key || m.id || m, label: m.label || m.name || m }))
      } catch (e) {
        p.methods = [{ key: 'upi', label: 'UPI' }, { key: 'card', label: 'Card' }, { key: 'netbanking', label: 'Net banking' }]
      }
    }
    return new Promise((resolve) => {
      Object.assign(p, { open: true, amount: amountLabel, method: p.methods[0]?.key || '' })
      $ui()._payResolve = resolve
    })
  }

  // ── Razorpay checkout ───────────────────────────────────────────────
  let razorpayLoading = null
  function loadRazorpay() {
    if (window.Razorpay) return Promise.resolve()
    if (razorpayLoading) return razorpayLoading
    razorpayLoading = new Promise((resolve, reject) => {
      const s = document.createElement('script')
      s.src = 'https://checkout.razorpay.com/v1/checkout.js'
      s.onload = () => resolve()
      s.onerror = () => { razorpayLoading = null; reject(new Error("Couldn't load the payment page. Check your connection and try again.")) }
      document.head.appendChild(s)
    })
    return razorpayLoading
  }

  /**
   * Opens Razorpay's checkout for [checkout] (the server's `checkout` block)
   * and resolves with what it hands back on success. Closing it rejects with
   * `cancelled` set — nothing was charged.
   */
  async function razorpayPay(checkout) {
    await loadRazorpay()
    return new Promise((resolve, reject) => {
      const rzp = new window.Razorpay({
        key: checkout.key_id,
        order_id: checkout.razorpay_order_id,
        amount: checkout.amount,
        currency: checkout.currency || 'INR',
        name: checkout.name || 'INTHES',
        description: checkout.description || '',
        image: checkout.image || 'https://inthesjobs.com/brand/inthes-pay-logo.png',
        prefill: checkout.prefill || {},
        notes: checkout.notes || {},
        theme: { color: '#EB0401' },
        handler: (r) => resolve({
          razorpay_payment_id: r.razorpay_payment_id,
          razorpay_order_id: r.razorpay_order_id,
          razorpay_signature: r.razorpay_signature,
        }),
        modal: {
          ondismiss: () => {
            const err = new Error('Payment cancelled. You were not charged.')
            err.cancelled = true
            reject(err)
          },
        },
      })
      rzp.on('payment.failed', (r) => {
        // Razorpay lets the payer retry in the same window; this is only
        // reported, and the window stays open.
        if (r && r.error && r.error.description) toast(r.error.description, true)
      })
      rzp.open()
    })
  }

  /**
   * Settles order [orderId]. [checkout] is the `checkout` block the server
   * returned when the order was opened: for Razorpay it opens the payment
   * window first, and the payment it returns is what the server verifies.
   */
  async function confirmOrder(orderId, checkout = null) {
    const isRazorpay = checkout && checkout.requires_sdk && checkout.gateway === 'razorpay'
    let payload = {}
    if (isRazorpay) {
      try {
        payload = await razorpayPay(checkout)
      } catch (e) {
        // Closed the window — but a QR may already have been paid on a phone.
        // Ask Razorpay before calling it cancelled.
        if (e.cancelled) {
          const paid = await syncOrder(orderId, 2)
          if (paid) return paid
        }
        throw e
      }
    }
    let res
    try {
      res = await api(`/payments/orders/${orderId}/confirm`, { method: 'POST', body: { gateway_payload: payload } })
    } catch (e) {
      // 409: paid but still processing at Razorpay — keep checking for a bit.
      if (e.status === 409 && isRazorpay) {
        const paid = await syncOrder(orderId, 6)
        if (paid) return paid
        e.pending = true
      }
      throw e
    }
    const order = res.data?.order || res.data
    if (isRazorpay && order?.status === 'created') {
      const paid = await syncOrder(orderId, 6)
      if (paid) return paid
    }
    // Taken but not settled yet (payment_order.dart isPending): not a failure.
    // Thrown so no caller toasts success; `pending` lets it say so calmly.
    if (order?.status === 'pending') {
      const err = new Error("Your payment is processing. We'll apply it as soon as it completes.")
      err.pending = true
      throw err
    }
    if (order?.status === 'created') {
      const err = new Error("Your payment is processing. We'll apply it as soon as it completes.")
      err.pending = true
      throw err
    }
    if (order?.status && order.status !== 'paid') throw new Error(order.failure_reason || 'Payment failed. You were not charged.')
    return order
  }

  /**
   * Asks the server to check order [orderId] with Razorpay, up to [tries]
   * times a few seconds apart. Resolves with the order once it is paid,
   * or null if it still isn't.
   */
  async function syncOrder(orderId, tries) {
    for (let i = 0; i < tries; i++) {
      if (i) await new Promise((r) => setTimeout(r, 4000))
      try {
        const res = await api(`/payments/orders/${orderId}/sync`, { method: 'POST' })
        const order = res.data?.order || res.data
        if (order?.status === 'paid') return order
        if (order?.status && order.status !== 'created') return null
      } catch (e) { /* try again */ }
    }
    return null
  }

  // ── reference data ──────────────────────────────────────────────────
  function opt(key) {
    const v = $opts().data?.[key]
    return Array.isArray(v) ? v : []
  }
  const citiesOf = (state) => ($opts().data?.state_cities || {})[state] || []

  async function copy(text, done = 'Link copied') {
    try { await navigator.clipboard.writeText(text); toast(done) } catch (e) { toast(text) }
  }

  async function share(title, url) {
    if (navigator.share) { try { await navigator.share({ title, url }) } catch (e) { /* cancelled */ } return }
    copy(url)
  }

  function toggleIn(list, value, max) {
    const i = list.indexOf(value)
    if (i !== -1) { list.splice(i, 1); return }
    if (max && list.length >= max) { toast(`You can pick up to ${max}.`, true); return }
    list.push(value)
  }


  // ── combo pickers (site/ui/combo) ───────────────────────────────────
  /**
   * The rows a combo shows: the whole list until the user types, then the
   * entries containing what they typed. The "Add your own" row is the
   * partial's own last row, after these.
   */
  function comboList(items, value, typing) {
    const all = Array.isArray(items) ? items : []
    const q = String(value || '').trim().toLowerCase()
    if (!typing || !q) return all
    return all.filter((i) => String(i).toLowerCase().includes(q))
  }
  /** Something typed that the list doesn't already have. */
  function comboCanAdd(items, value) {
    const v = String(value || '').trim().toLowerCase()
    if (!v) return false
    return !(Array.isArray(items) ? items : []).some((i) => String(i).toLowerCase() === v)
  }

  // ── places (core/utils/geocoder.dart + location_capture.dart) ───────
  const PLUS_CODE = /^[23456789CFGHJMPQRVWX]{2,8}\+[23456789CFGHJMPQRVWX]{0,3}$/

  /** Parts split on commas, trimmed, with blanks, plus codes and repeats dropped (LocationCapture.joinAddressParts). */
  function joinAddressParts(parts) {
    const out = []
    for (const part of parts) {
      for (const token of String(part || '').split(',')) {
        const v = token.trim()
        if (!v || v.toLowerCase() === 'unnamed road' || PLUS_CODE.test(v.toUpperCase())) continue
        if (out.some((e) => e.toLowerCase() === v.toLowerCase())) continue
        out.push(v)
      }
    }
    return out.join(', ')
  }

  /**
   * The street part of an address — house/flat no., street, area — without
   * the city, state, pincode and country (LocationCapture.localityOf):
   * "21-987, Jeedimetla" out of "21-987, Jeedimetla, Hyderabad, Telangana".
   * It used to keep only the first comma part, which for a house is just its number.
   */
  function localityOf(address, city = '', state = '') {
    // Compared loosely, so "Pune District" goes with city "Pune".
    const drop = new Set([city, state, 'india'].map((s) => nameKey(s)).filter(Boolean))
    return String(address || '').split(',').map((p) => p.trim()).filter(Boolean)
      .filter((p) => !drop.has(nameKey(p)) && !/^\d{6}$/.test(p)).join(', ')
  }

  /**
   * Coordinates → { address, city, district, state, pincode } (Geocoder.placemarks), or null.
   * OpenStreetMap's public reverse geocoder: the app's Google key is not
   * enabled for browser geocoding, and it does not belong in page source.
   */
  async function reverseGeocode(lat, lng) {
    try {
      const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&accept-language=en&lat=${lat}&lon=${lng}`)
      if (!res.ok) return null
      const a = (await res.json()).address || {}
      const city = a.city || a.town || a.village || a.municipality || ''
      const state = a.state || ''
      // Ward / zone names ("Ward 130 Subash Nagar") are administrative, not an address line.
      const area = (v) => (v && !/^ward\b/i.test(v) && !/municipal corporation|zone$/i.test(v) ? v : '')
      // Mandal / tehsil / taluka: OSM files it under county (or municipality).
      const subDistrict = a.county || (a.municipality && a.municipality !== city ? a.municipality : '') || a.subdistrict || ''
      const district = a.state_district || a.district || ''
      return {
        // The full address, most specific first: house → street → area →
        // village / town → mandal → district → state. localityOf() later drops
        // whatever ends up in the City / State fields.
        address: joinAddressParts([
          a.house_number, a.house_name, a.building, a.amenity, a.shop, a.office, a.road, a.neighbourhood, a.residential,
          a.quarter, a.industrial, area(a.suburb), area(a.city_district), a.hamlet, a.village, a.town, city,
          subDistrict, district, state,
        ]),
        city, district: district || a.county || '', subDistrict, state, pincode: a.postcode || '',
        // Each piece separately, for anyone who needs one of them.
        parts: {
          house: a.house_number || a.house_name || a.building || '', road: a.road || '',
          area: area(a.suburb) || a.neighbourhood || a.residential || a.quarter || '',
          village: a.village || a.hamlet || '', town: a.town || a.city || '', subDistrict, district, state,
          pincode: a.postcode || '',
        },
        // Every place name around the point, nearest first — a village's own
        // name is rarely on the city list, but its district usually is.
        names: [a.city, a.town, a.municipality, a.city_district, a.village, a.suburb, a.state_district, a.county, a.district].filter(Boolean),
      }
    } catch (e) { return null }
  }

  /**
   * A place name reduced for comparing: "Ranga Reddy District" and
   * "Rangareddy", "Hanamkonda" and "Hanumakonda", "Bengaluru Urban" and
   * "Bengaluru" all compare equal.
   */
  const NAME_ALIASES = {
    hanamkonda: 'hanumakonda', bangalore: 'bengaluru', mysore: 'mysuru', gurgaon: 'gurugram',
    mangalore: 'mangaluru', belgaum: 'belagavi', bombay: 'mumbai', calcutta: 'kolkata', madras: 'chennai',
    trivandrum: 'thiruvananthapuram', cochin: 'kochi', ernakulam: 'kochi', vizag: 'visakhapatnam',
    allahabad: 'prayagraj', baroda: 'vadodara', pondicherry: 'puducherry', newdelhi: 'delhi',
    poona: 'pune', gulbarga: 'kalaburagi', shimoga: 'shivamogga', tumkur: 'tumakuru', bellary: 'ballari',
    bijapur: 'vijayapura', hubli: 'hubballi', mahbubnagar: 'mahabubnagar', bhupalpally: 'jayashankarbhupalpally',
    yadadri: 'yadadribhuvanagiri', medchal: 'medchalmalkajgiri', malkajgiri: 'medchalmalkajgiri',
    asifabad: 'kumurambheemasifabad', kothagudem: 'bhadradrikothagudem', gadwal: 'jogulambagadwal', sircilla: 'rajannasircilla',
  }
  function nameKey(s) {
    const k = String(s || '').toLowerCase()
      .replace(/\b(district|dist|mandal|tehsil|taluka|taluk|division|urban|rural|city|municipal corporation|nagar nigam)\b/g, '')
      .replace(/[^a-z]/g, '')
    return NAME_ALIASES[k] || k
  }

  /**
   * The names the map gives for [lat, lng] looked at from further out —
   * zoom 10 is the city / town that contains the point, zoom 8 its district.
   * For a village whose own name and district are not on our list, this is
   * the town the map itself says it belongs to.
   */
  async function widerNames(lat, lng) {
    const names = []
    for (const zoom of [10, 8]) {
      try {
        const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&accept-language=en&zoom=${zoom}&lat=${lat}&lon=${lng}`)
        if (!res.ok) continue
        const j = await res.json()
        const a = j.address || {}
        names.push(j.name, a.city, a.town, a.municipality, a.city_district, a.county, a.state_district, a.district)
      } catch (e) { /* keep what we have */ }
    }
    return names.filter(Boolean)
  }

  /**
   * placeIn, and when the point's own names give no city, asks the map again
   * from further out (widerNames) before giving up — so a village still gets
   * the city or district it sits in. All from the map; nothing stored.
   */
  async function locate(place, lat, lng, cities = null, maxKm = 80) {
    // The server first (GET /places/resolve): it knows every pincode's
    // district (India Post), so a village or taluk town lands in the right
    // district rather than a name that merely appears in its address.
    if (place && !cities) {
      try {
        const q = new URLSearchParams()
        for (const k of ['city', 'district', 'state', 'address', 'pincode']) {
          const v = String(place[k] || '').trim()
          if (v) q.set(k, v.slice(0, k === 'address' ? 300 : 120))
        }
        const r = ((await api('/places/resolve?' + q.toString())) || {}).data || {}
        const states = ($opts().data || {}).state_cities || {}
        if (r.state && states[r.state]) {
          if (r.district && states[r.state].includes(r.district)) return { state: r.state, city: r.district }
          place = Object.assign({}, place, { state: r.state })
        }
      } catch (e) { /* offline: the map's own names below */ }
    }
    let found = placeIn(place, lat, lng, cities, maxKm)
    if (found.city || lat == null || lng == null) return found
    const wider = await widerNames(lat, lng)
    if (!wider.length) return found
    const more = Object.assign({}, place || {}, { names: [...((place && place.names) || []), ...wider] })
    found = placeIn(more, lat, lng, cities, maxKm)
    return found
  }

  /** Straight-line km between two points (good enough for "nearest city"). */
  function kmBetween(lat1, lng1, lat2, lng2) {
    return Math.hypot(lat2 - lat1, (lng2 - lng1) * Math.cos(lat1 * Math.PI / 180)) * 111
  }

  /**
   * The state and city on our lists for a reverse-geocoded [place] at
   * [lat, lng] — what every "Use current location" fills in. In order:
   *  1. the city / town itself is on the list;
   *  2. else its district is (a village → "Karimnagar");
   *  3. else the nearest listed city of that state, within [maxKm] (80 km).
   * Returns { state, city } — either may be '' when nothing fits.
   */
  function placeIn(place, lat, lng, cities = null, maxKm = 80) {
    const data = $opts().data || {}
    const states = data.state_cities || {}
    const coords = data.city_coordinates || {}
    let state = place ? findIn(Object.keys(states), place.state, place.address) : ''
    const list = cities || (state ? states[state] || [] : [])
    let city = place ? findIn(list, ...(place.names || [place.city, place.district]), place.address) : ''

    if (!city && lat != null && lng != null) {
      let best = null
      const pool = cities || (state ? list : Object.values(states).flat())
      for (const name of pool) {
        const c = coords[name]
        if (!c) continue
        const d = kmBetween(lat, lng, c.lat, c.lng)
        if (!best || d < best.d) best = { name, d }
      }
      if (best && best.d < maxKm) {
        city = best.name
        if (!state && !cities) state = Object.keys(states).find((st) => states[st].includes(best.name)) || ''
      }
    }
    return { state, city }
  }

  // ── chip icons (post_job_view / personal_fields / company_form_fields) ──
  /**
   * The icon the app shows on a chip, by what the chip is for — the same
   * rules as the app's _shiftIcon, _jobTypeIcon, _educationIcon, _genderIcon,
   * _maritalIcon, _sizeIcon and workplaceIcon. Names key into ICONS.
   */
  function chipIcon(kind, value) {
    const v = String(value || '').toLowerCase()
    switch (kind) {
      case 'shift':
        if (v.includes('day')) return 'sun'
        if (v.includes('night')) return 'moon'
        if (v.includes('rotat')) return 'rotate'
        return 'clock'
      case 'jobType':
        if (v.includes('part')) return 'timer'
        if (v.includes('contract')) return 'fileText'
        if (v.includes('intern')) return 'graduation'
        if (v.includes('home') || v.includes('remote')) return 'houseWork'
        return 'briefcase'
      case 'education':
        if (v.includes('post')) return 'award'
        if (v.includes('graduate')) return 'graduation'
        if (v.includes('diploma') || v.includes('iti')) return 'wrench'
        return 'bookOpen'
      case 'gender':          // a job's preferred gender: "Any" is a group
        return v === 'male' ? 'mars' : v === 'female' ? 'venus' : 'usersRound'
      case 'personGender':    // a person's own gender
        return v === 'male' ? 'mars' : v === 'female' ? 'venus' : 'user'
      case 'marital':
        return v === 'married' ? 'heart' : v === 'other' ? 'moreVertical' : 'user'
      case 'size':
        return v.startsWith('small') ? 'user' : v.startsWith('mid') ? 'users' : 'usersRound'
      case 'workplace':
        if (v.includes('college') || v.includes('school') || v.includes('institute')) return 'graduation'
        return 'building'
      case 'experience':
        return 'history'
    }
    return null
  }

  // ── map picker ("Choose on map" — the app's location_picker) ─────────
  // Leaflet + OpenStreetMap tiles, loaded the first time the map opens, so
  // no page pays for it until someone needs it. No API key involved.
  const LEAFLET = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/'
  let leafletLoading = null
  function loadLeaflet() {
    if (window.L) return Promise.resolve(window.L)
    if (leafletLoading) return leafletLoading
    leafletLoading = new Promise((resolve, reject) => {
      const css = document.createElement('link')
      css.rel = 'stylesheet'
      css.href = LEAFLET + 'leaflet.min.css'
      document.head.appendChild(css)
      const js = document.createElement('script')
      js.src = LEAFLET + 'leaflet.min.js'
      js.onload = () => resolve(window.L)
      js.onerror = () => { leafletLoading = null; reject(new Error('The map could not be loaded. Check your connection.')) }
      document.head.appendChild(js)
    })
    return leafletLoading
  }

  let mapInstance = null
  let mapMarker = null

  /**
   * Opens the map. Resolves with { lat, lng } when "Use this location" is
   * pressed, or null when closed. Starts at [start], else the place named by
   * [near] ("Hyderabad, Telangana"), else the device's position, else India.
   */
  async function pickOnMap(start = null, near = '') {
    const ui = $ui()
    Object.assign(ui.map, { open: true, loading: true, error: '', picked: null })
    let L
    try { L = await loadLeaflet() } catch (e) { ui.map.loading = false; ui.map.error = e.message; return new Promise((r) => { ui._mapResolve = r }) }
    await new Promise((r) => setTimeout(r, 30))
    const el = document.getElementById('inthes-map')
    if (!mapInstance) {
      mapInstance = L.map(el, { zoomControl: true, attributionControl: true }).setView([22.5, 79], 5)
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '&copy; OpenStreetMap contributors',
      }).addTo(mapInstance)
      mapMarker = L.marker([22.5, 79], { draggable: true }).addTo(mapInstance)
      const set = (ll) => { mapMarker.setLatLng(ll); ui.map.picked = { lat: ll.lat, lng: ll.lng } }
      mapInstance.on('click', (e) => set(e.latlng))
      mapMarker.on('dragend', () => set(mapMarker.getLatLng()))
    }
    mapInstance.invalidateSize()
    const go = (lat, lng, zoom) => {
      mapInstance.setView([lat, lng], zoom)
      mapMarker.setLatLng([lat, lng])
      ui.map.picked = { lat, lng }
    }
    if (start && Number.isFinite(Number(start.lat))) {
      go(Number(start.lat), Number(start.lng), 17)
    } else {
      let placed = false
      if (near) {
        try {
          const res = await fetch(`https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=in&q=${encodeURIComponent(near)}`)
          const hit = res.ok ? (await res.json())[0] : null
          if (hit) { go(Number(hit.lat), Number(hit.lon), 13); placed = true }
        } catch (e) { /* fall through */ }
      }
      if (!placed) {
        try { const pos = await currentPosition(); go(pos.coords.latitude, pos.coords.longitude, 15) } catch (e) { ui.map.picked = null }
      }
    }
    ui.map.loading = false
    return new Promise((resolve) => { ui._mapResolve = resolve })
  }

  /** Searches a place on the open map ("Suraram, Hyderabad") and moves the pin there. */
  async function searchMap(q) {
    const ui = $ui()
    if (!mapInstance || !String(q || '').trim()) return
    if (ui.map.suggestions.length) { pickSuggestion(ui.map.suggestions[0]); return }
    ui.map.searching = true
    try {
      const res = await fetch(`https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=in&q=${encodeURIComponent(q)}`)
      const hit = res.ok ? (await res.json())[0] : null
      if (hit) {
        const lat = Number(hit.lat), lng = Number(hit.lon)
        mapInstance.setView([lat, lng], 16)
        mapMarker.setLatLng([lat, lng])
        ui.map.picked = { lat, lng }
      } else toast('No place found by that name', true)
    } catch (e) { toast('Search failed. Try again.', true) }
    ui.map.searching = false
  }

  /**
   * Suggestions while typing in the map search (debounced). Photon — the
   * OpenStreetMap search built for type-ahead — limited to India and ranked
   * near what the map shows; Nominatim if Photon is down.
   */
  let suggestTimer = null
  let suggestSeq = 0
  function suggestMap(q) {
    const ui = $ui()
    clearTimeout(suggestTimer)
    const text = String(q || '').trim()
    if (text.length < 3) { ui.map.suggestions = []; return }
    suggestTimer = setTimeout(async () => {
      const seq = ++suggestSeq
      const c = mapInstance ? mapInstance.getCenter() : null
      let list = []
      try {
        const near = c ? `&lat=${c.lat}&lon=${c.lng}` : ''
        const res = await fetch(`https://photon.komoot.io/api/?q=${encodeURIComponent(text)}&limit=7&lang=en&bbox=68,6,98,37.5${near}`)
        const feats = res.ok ? (await res.json()).features || [] : []
        list = feats.filter((f) => (f.properties?.countrycode || 'IN') === 'IN').map((f) => {
          const p = f.properties || {}
          const title = p.name || p.street || p.city || p.county || ''
          const sub = joinAddressParts([p.street && p.name !== p.street ? p.street : '', p.locality, p.district, p.city !== title ? p.city : '', p.county, p.state, p.postcode])
          return { title, sub, lat: f.geometry.coordinates[1], lng: f.geometry.coordinates[0] }
        })
      } catch (e) { list = [] }
      if (!list.length) {
        try {
          const res = await fetch(`https://nominatim.openstreetmap.org/search?format=jsonv2&limit=6&countrycodes=in&accept-language=en&q=${encodeURIComponent(text)}`)
          list = (res.ok ? await res.json() : []).map((h) => {
            const [title, ...rest] = String(h.display_name || '').split(',')
            return { title: title.trim(), sub: rest.join(',').replace(/,\s*India$/, '').trim(), lat: Number(h.lat), lng: Number(h.lon) }
          })
        } catch (e) { list = [] }
      }
      // Drop repeats; ignore an answer overtaken by newer typing.
      const seen = new Set()
      list = list.filter((s) => s.title && !seen.has(s.title + '|' + s.sub) && seen.add(s.title + '|' + s.sub))
      if (seq === suggestSeq && ui.map.open) ui.map.suggestions = list
    }, 350)
  }

  /** A suggestion chosen: the pin and the map move there. */
  function pickSuggestion(s) {
    const ui = $ui()
    ui.map.suggestions = []
    ui.map.q = s.sub ? `${s.title}, ${s.sub}` : s.title
    if (!mapInstance) return
    mapInstance.setView([s.lat, s.lng], 16)
    mapMarker.setLatLng([s.lat, s.lng])
    ui.map.picked = { lat: s.lat, lng: s.lng }
  }

  function closeMap(use) {
    const ui = $ui()
    ui.map.suggestions = []
    const value = use && ui.map.picked ? { ...ui.map.picked } : null
    ui.map.open = false
    const r = ui._mapResolve
    ui._mapResolve = null
    if (r) r(value)
  }

  /** The browser's position, as a promise. Rejects with the GeolocationPositionError. */
  function currentPosition() {
    return new Promise((resolve, reject) => {
      if (!navigator.geolocation) { reject(Object.assign(new Error('unsupported'), { code: 2 })); return }
      navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: true, timeout: 15000 })
    })
  }

  /** The entry of `list` named by any of `texts` — exact first, then as a whole word, longest first (stateIn / cityIn). */
  function findIn(list, ...texts) {
    const byLength = [...(list || [])].sort((a, b) => b.length - a.length)
    for (const t of texts) {
      const want = String(t || '').trim().toLowerCase()
      const exact = want && byLength.find((c) => c.toLowerCase() === want)
      if (exact) return exact
    }
    for (const t of texts) {
      const text = String(t || '').toLowerCase()
      if (!text) continue
      const hit = byLength.find((c) => new RegExp('\\b' + c.toLowerCase().replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b').test(text))
      if (hit) return hit
    }
    // Spelling and suffix differences: "Rangareddy", "Hanamkonda", "Karimnagar District".
    for (const t of texts) {
      const want = nameKey(t)
      if (want.length < 3) continue
      const hit = byLength.find((c) => nameKey(c) === want)
      if (hit) return hit
    }
    return ''
  }

  /** Resolves once the session is restored (`$store.auth.ready`). Page inits await it before loading signed-in data. */
  let readyResolve
  const readyPromise = new Promise((r) => { readyResolve = r })
  const whenReady = () => readyPromise

  window.Inthes = {
    api, upload, qs, loadMe, whenReady,
    signIn, closeSignIn, sendOtp, verifyOtp, signOut, confirmSignOut, pickRole, startAs, backToWelcome,
    requireRole, openSwitch, cancelSwitch, continueSwitch, inferRole, ROLE_LABEL,
    /**
     * A link into the other kind of account's area:
     * `@click="Inthes.guardArea($event, 'recruiter')"` opens the switch
     * dialog instead of following it when the session is the other kind.
     */
    guardArea(event, role, next) {
      const a = $auth()
      if (!a.token || !a.role || a.role === role) return true
      if (event) event.preventDefault()
      openSwitch(role, next || (event && event.currentTarget && event.currentTarget.getAttribute('href')) || '')
      return false
    },
    toast, confirm, pay, confirmOrder,
    takePhoto, captureCamera, retakeCamera, closeCamera, cameraFallback,
    recordVideo, startRecording, stopRecording, retakeRecording, closeRecorder, recorderFallback, pickOnMap, searchMap, suggestMap, pickSuggestion, closeMap, chipIcon,
    opt, citiesOf, copy, share, toggleIn, comboList, comboCanAdd,
    reverseGeocode, currentPosition, joinAddressParts, localityOf, findIn, placeIn, locate, kmBetween,
    fmtNumber, rupees, timeAgo, fmtDate, initials, clone,
    store,
    storeUrl: () => window.INTHES_CONFIG?.storeUrl || '/get-app/go',
  }

  // ── stores ──────────────────────────────────────────────────────────
  document.addEventListener('alpine:init', () => {
    Alpine.store('auth', {
      token: store.get(TOKEN_KEY) || '',
      user: (() => { try { return JSON.parse(store.get(USER_KEY) || 'null') } catch (e) { return null } })(),
      me: null,
      ready: false,
      employer: null, // an employer account's contact card (GET /recruiter/profile)
      modal: { open: false, stage: 'welcome', canWelcome: true, phone: '', otp: '', role: 'candidate', lockRole: false, next: '', switching: false, verificationId: '', busy: false, error: '', resendIn: 0, reason: '', _timer: null },
      get signedIn() { return !!this.token },
      /** 'candidate' | 'recruiter' | '' (signed out, or not known yet). */
      get role() { return this.token ? (this.user?.role || '') : '' },
      get isSeeker() { return this.role === 'candidate' },
      get isEmployer() { return this.role === 'recruiter' },
      get roleLabel() { return ROLE_LABEL[this.role] || '' },
      /** Signed in as the `role` kind of account. */
      is(role) { return !!this.token && this.role === role },
      get name() { return this.isEmployer ? (this.employer?.contact_person_name || '') : (this.me?.name || '') },
      get firstName() { return (this.name || '').trim().split(/\s+/)[0] || '' },
      get phone() { return this.user?.phone || this.me?.phone || '' },
    })

    Alpine.store('ui', {
      toast: '',
      toastError: false,
      confirm: { open: false, title: '', message: '', ok: 'OK', cancel: 'Cancel', danger: false },
      pay: { open: false, amount: '', methods: [], method: '' },
      camera: { open: false, starting: false, error: '', shot: '', facing: 'user' },
      map: { open: false, loading: false, error: '', picked: null, searching: false, q: '', suggestions: [] },
      rec: { open: false, starting: false, error: '', clip: '', recording: false, elapsed: 0, max: 60, facing: 'user' },
      _cameraResolve: null,
      roleSwitch: { open: false, role: 'recruiter', next: '', at: 0 },
      _confirmResolve: null,
      _payResolve: null,
      closeConfirm(result) {
        this.confirm.open = false
        const r = this._confirmResolve
        this._confirmResolve = null
        if (r) r(result)
      },
      closePay(ok) {
        this.pay.open = false
        const r = this._payResolve
        this._payResolve = null
        if (r) r(ok ? this.pay.method : null)
      },
    })

    Alpine.store('opts', { data: {}, ready: false })
  })

  // Session restore + options, once Alpine is up.
  document.addEventListener('alpine:initialized', async () => {
    api('/config/options').then((r) => { $opts().data = r.data || {}; $opts().ready = true }).catch(() => {})
    const a = $auth()
    // One-time carry-over from the old employer area.
    if (!a.token && store.get('inthes.employer.token')) {
      a.token = store.get('inthes.employer.token')
      store.set(TOKEN_KEY, a.token)
      store.set('inthes.employer.token', null)
      store.set('inthes.employer.user', null)
    }
    if (a.token) {
      await inferRole()
      try { await loadMe() } catch (e) { /* 401 already signed out */ }
    }
    // The other kind of account on an area's pages: explain and offer the switch.
    if (a.token && a.role) {
      const here = location.pathname + location.search
      if (onEmployerArea() && a.role !== 'recruiter') openSwitch('recruiter', here)
      else if (onAccountArea() && a.role !== 'candidate' && !anyRolePage()) openSwitch('candidate', here)
    }
    a.ready = true
    readyResolve()
    window.dispatchEvent(new CustomEvent('inthes:ready'))
  })
})()
