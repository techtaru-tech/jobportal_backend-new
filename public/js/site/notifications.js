/**
 * The header's bell and the Messages icon's dot, on every page.
 *
 * `Alpine.store('notif')` holds the latest notifications for the signed-in
 * account's own side — an employer account reads the recruiter inbox, a job
 * seeker account the job seeker's (one account, one job; the API refuses the
 * other audience) — the unread counts, and `go(n)`: where a notification
 * leads, the app's NotificationRouter mapped onto website URLs.
 *
 * There is no count endpoint, so both dots come from the lists: refreshed when
 * the bell opens, on sign-in, and every 60s while the tab is visible.
 */
;(function () {
  // Kept polling while the tab is hidden too — that is when a system
  // notification is worth anything.
  const REFRESH_MS = 30000

  /** 'unsupported' | 'default' | 'granted' | 'denied' */
  const permission = () => (typeof Notification === 'undefined' ? 'unsupported' : Notification.permission)

  const enc = encodeURIComponent
  const isEmployer = () => Alpine.store('auth').role === 'recruiter'

  /** Where a notification goes — NotificationRouter.open, rule for rule, as website URLs. */
  async function routeFor(n) {
    const recruiter = n.audience === 'recruiter'
    const appId = n.application_id || null
    const jobId = n.job_id || null
    const convId = n.conversation_id || appId
    if (n.type === 'new_message' && convId) {
      return (recruiter ? '/employer/messages?c=' : '/account/messages?c=') + enc(convId)
    }
    if (appId) {
      if (recruiter) return jobId ? `/employer/jobs/${enc(jobId)}?a=${enc(appId)}` : '/employer/messages?c=' + enc(appId)
      return '/account/applications/' + enc(appId)
    }
    if (jobId) {
      // Public job pages are keyed by the job code; a notification only carries the id.
      if (recruiter) return '/employer/jobs/' + enc(jobId)
      try {
        const res = await Inthes.api('/jobs/' + enc(jobId))
        if (res.data?.code) return '/jobs/' + enc(res.data.code)
      } catch (e) { /* fall through */ }
      return '/jobs?job=' + enc(jobId)
    }
    return '' // a plain notice: nowhere to go, as in the app
  }

  function iconFor(n) {
    if (n.type === 'new_message') return 'message'
    if (n.type === 'job_match') return 'briefcase'
    if (n.type === 'application_update') return 'clipboard'
    return 'bell'
  }

  document.addEventListener('alpine:init', () => {
    Alpine.store('notif', {
      items: [],
      loaded: false,
      busy: false,
      unread: 0,
      chatUnread: 0,
      _timer: null,
      _seq: 0,
      // Ids already seen: a refresh announces only what arrived since.
      _seen: null,
      alertsTick: 0,

      get alertsState() { return this.alertsTick >= 0 ? permission() : 'unsupported' },

      /** Asks the browser — from a click (browsers ignore a prompt on load). */
      async enableAlerts() {
        if (permission() !== 'default') return
        try { await Notification.requestPermission() } catch (e) { /* an answer, not an error */ }
        this.alertsTick++
      },

      /** A system notification for each notification that wasn't there before. */
      _announce(items) {
        const ids = items.map((x) => x.id)
        if (this._seen === null) { this._seen = new Set(ids); return } // the backlog is not news
        const fresh = items.filter((x) => !x.read && !this._seen.has(x.id))
        ids.forEach((id) => this._seen.add(id))
        if (!fresh.length || permission() !== 'granted') return
        fresh.slice(0, 3).forEach((n) => {
          try {
            const note = new Notification('Inthes', {
              body: n.text || n.title || 'You have a new notification',
              tag: 'inthes-' + n.id,
              icon: '/brand/inthes-mark.png',
            })
            note.onclick = () => { window.focus(); note.close(); this.go(n) }
          } catch (e) { /* the OS can refuse; the bell still updated */ }
        })
      },

      get audience() { return isEmployer() ? 'recruiter' : 'jobSeeker' },
      get chatSide() { return isEmployer() ? 'recruiter' : 'candidate' },
      get messagesUrl() { return isEmployer() ? '/employer/messages' : '/account/messages' },
      get allUrl() { return '/account/notifications' },
      get latest() { return this.items.slice(0, 8) },

      icon: iconFor,
      routeFor,

      async refresh() {
        // Not before the session knows which kind of account it is.
        if (!Alpine.store('auth').token || !Alpine.store('auth').role) return
        const seq = ++this._seq
        this.busy = true
        const [n, c] = await Promise.allSettled([
          Inthes.api('/notifications' + Inthes.qs({ audience: this.audience })),
          Inthes.api('/conversations' + Inthes.qs({ as: this.chatSide, per_page: 100 })),
        ])
        if (seq !== this._seq) return
        if (n.status === 'fulfilled') {
          this._announce(n.value.data || [])
          this.items = n.value.data || []
          this.unread = this.items.filter((x) => !x.read).length
          this.loaded = true
        }
        if (c.status === 'fulfilled') {
          this.chatUnread = (c.value.data || []).reduce((s, x) => s + (Number(x.unread_count) || 0), 0)
        }
        this.busy = false
      },

      async markAll() {
        try {
          await Inthes.api('/notifications/read', { method: 'POST', body: { audience: this.audience } })
          this.items = this.items.map((x) => ({ ...x, read: true }))
          this.unread = 0
        } catch (e) { Inthes.toast(e.message, true) }
      },

      async go(n) {
        const url = await routeFor(n)
        if (url) location.href = url
      },

      start() {
        this.refresh()
        clearInterval(this._timer)
        this._timer = setInterval(() => this.refresh(), REFRESH_MS)
      },

      stop() {
        clearInterval(this._timer)
        this._timer = null
        this._seq++
        Object.assign(this, { items: [], loaded: false, unread: 0, chatUnread: 0, busy: false, _seen: null })
      },
    })
  })

  window.addEventListener('inthes:ready', () => { if (Alpine.store('auth').token) Alpine.store('notif').start() })
  window.addEventListener('inthes:signed-in', () => Alpine.store('notif').start())
  window.addEventListener('inthes:signed-out', () => Alpine.store('notif').stop())
  // The permission prompt needs a click: the first one on the page, once
  // signed in, asks (once — after an answer the browser remembers it).
  document.addEventListener('click', () => {
    const s = window.Alpine && Alpine.store('notif')
    if (s && s._timer && permission() === 'default') s.enableAlerts()
  }, { capture: true })
  // Back from another tab: catch up at once rather than at the next minute.
  document.addEventListener('visibilitychange', () => {
    const s = window.Alpine && Alpine.store('notif')
    if (s && s._timer && document.visibilityState === 'visible') s.refresh()
  })
})()
