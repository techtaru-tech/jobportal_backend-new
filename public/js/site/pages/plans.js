/**
 * Plans — /account/plan (audience jobSeeker) and /employer/plan (recruiter).
 *
 * The app's subscription screen as a pricing page: GET /subscription carries
 * both sides' plans and the active one; a paid plan is bought with the
 * two-step payment flow (POST /payments/orders → confirm), Free is a direct
 * switch (POST /subscription accepts free plans only). The employer page also
 * shows the free job posts left and the plan running (GET /recruiter/job-plans).
 */
;(function () {
  const enc = encodeURIComponent

  document.addEventListener('alpine:init', () => {
    Alpine.data('plansPage', ({ audience }) => ({
      audience, // 'jobSeeker' | 'recruiter'
      sub: null,
      loadError: '',
      busy: '', // the plan id being bought / switched to
      orders: [],
      ordersLoaded: false,
      jobPlans: null,
      // Employer plans are per company: the one a plan is bought for.
      company: '',

      async init() {
        await Inthes.whenReady()
        window.addEventListener('inthes:signed-in', () => this.load())
        if (Alpine.store('auth').token) this.load()
      },

      async load() {
        this.loadError = ''
        try {
          const res = await Inthes.api('/subscription')
          this.sub = res.data || null
        } catch (e) { this.loadError = e.message }
        this.loadOrders()
        if (this.audience === 'recruiter') {
          Inthes.api('/recruiter/job-plans').then((r) => {
            this.jobPlans = r.data || null
            const list = this.companies
            if (!list.find((c) => c.id === this.company)) {
              this.company = (list.find((c) => !c.active_plan) || list[0] || {}).id || ''
            }
          }).catch(() => { this.jobPlans = null })
        }
      },

      async loadOrders() {
        try {
          const res = await Inthes.api('/payments/orders')
          const all = res.data?.orders || res.data || []
          this.orders = all.filter((o) => !o.audience || o.audience === this.audience)
        } catch (e) { this.orders = [] }
        this.ordersLoaded = true
      },

      get plans() { return this.sub?.plans?.[this.audience] || [] },
      get companies() { return this.jobPlans?.companies || [] },
      get pickedCompany() { return this.companies.find((c) => c.id === this.company) || null },
      get active() { return this.sub?.active?.[this.audience] || null },
      get currentPlan() { return this.plans.find((p) => p.id === this.active?.plan_id) || this.plans.find((p) => p.is_free) || null },
      isCurrent(plan) {
        // Employer plans are bought per company, so one is never "current"
        // for the whole account.
        if (this.audience === 'recruiter' && !plan.is_free) return false
        return plan.id === (this.active?.plan_id || this.plans.find((p) => p.is_free)?.id)
      },

      /** Free while a paid plan runs: it comes back on its own when the plan ends. */
      isLocked(plan) { return plan.is_free && !!this.currentPlan && !this.currentPlan.is_free },

      buttonLabel(plan) {
        if (this.isCurrent(plan)) return 'Current plan'
        if (this.isLocked(plan)) return 'After your plan ends'
        if (plan.is_free) return 'Switch to Free'
        if (this.audience === 'recruiter' && this.pickedCompany) return 'Get it for ' + this.pickedCompany.name
        return 'Upgrade'
      },

      async choose(plan) {
        if (this.isCurrent(plan) || this.isLocked(plan) || this.busy) return
        if (!(await Inthes.requireRole(this.audience === 'recruiter' ? 'recruiter' : 'candidate', { reason: 'to change your plan' }))) return
        const audience = this.audience
        if (plan.is_free) {
          const cur = this.currentPlan
          const ok = await Inthes.confirm({
            title: 'Switch to Free?',
            message: cur && !cur.is_free ? `You will lose the ${cur.name} plan's features straight away. Payments already made are not refunded.` : '',
            ok: 'Switch to Free',
            danger: true,
          })
          if (!ok) return
        }
        this.busy = plan.id
        try {
          if (plan.is_free) {
            await Inthes.api('/subscription', { method: 'POST', body: { audience, plan_id: plan.id } })
          } else {
            const method = await Inthes.pay(plan.price_label || Inthes.rupees(plan.price_paise))
            if (!method) { this.busy = ''; return }
            const body = { audience, plan_id: plan.id, method }
            if (audience === 'recruiter' && this.company) body.organisation_id = this.company
            const res = await Inthes.api('/payments/orders', { method: 'POST', body })
            const order = res.data?.order || res.data
            if (!order?.id) throw new Error('Could not start the payment. Please try again.')
            await Inthes.confirmOrder(order.id, res.data?.checkout)
          }
          await this.load()
          Inthes.toast(plan.is_free ? 'You are on the Free plan'
            : `${plan.name} plan activated` + (audience === 'recruiter' && this.pickedCompany ? ` for ${this.pickedCompany.name}` : ''))
        } catch (e) {
          Inthes.toast(e.message, !e.pending) // pending: processing, not failed
          this.load()
        }
        this.busy = ''
      },

      // ── order history ────────────────────────────────────────────────
      /** One-off purchases come back named by their key; make those readable. */
      orderName(o) {
        const n = o.plan_name || o.plan_id || 'Payment'
        if (/^[a-z0-9_]+$/.test(n)) return (n.charAt(0).toUpperCase() + n.slice(1)).replace(/_/g, ' ')
        return n
      },

      statusClass(o) {
        if (o.status === 'paid') return 'bg-success-bg text-success'
        if (o.status === 'failed' || o.status === 'cancelled') return 'bg-danger-bg text-danger'
        return 'bg-surface-muted text-ink-secondary'
      },

      methodLabel(m) {
        return ({ upi: 'UPI', card: 'Card', netbanking: 'Net banking' })[m] || m || '—'
      },

      // ── job posts (employer) ─────────────────────────────────────────
      get jobPostsIntro() {
        const plans = this.jobPlans?.plans || (this.jobPlans?.plan ? [this.jobPlans.plan] : [])
        if (!plans.length) return ''
        const free = this.jobPlans.free_jobs || 0
        const lead = free ? `Your first ${free === 1 ? 'job post is' : free + ' job posts are'} free. ` : ''
        if (plans.length > 1) return lead + 'After that, choose one of the plans below. Prices include GST.'
        const p = plans[0]
        return lead + `The ${p.name} plan (${p.price_label} incl. GST) gives `
          + (p.job_posts ? `${p.job_posts} job posts` : 'unlimited job posts') + ` for ${p.days} days.`
      },
      get freePostsLine() {
        const left = this.jobPlans?.free_jobs_left || 0
        if (left) return left === 1 ? '1 free job post left' : `${left} free job posts left`
        return (this.jobPlans?.free_jobs || 0) ? 'Free job post used' : 'No free job posts'
      },

      postUrl: '/employer/jobs/new',
      jobUrl: (id) => '/employer/jobs/' + enc(id),
    }))
  })
})()
