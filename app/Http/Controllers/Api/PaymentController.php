<?php

namespace App\Http\Controllers\Api;

use App\Enums\NotificationAudience;
use App\Enums\PaymentMethod;
use App\Models\PaymentOrder;
use App\Services\Payments\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paying for a plan: open an order, then confirm it.
 *
 * Two calls rather than one because that is what a real gateway needs — the
 * order has to exist before its SDK can be handed anything, and the capture
 * has to be verified server-side afterwards. The test gateway settles without
 * a network hop, but the app drives the same two steps either way, so
 * switching to Razorpay changes nothing on the client beyond opening its
 * sheet between them.
 */
class PaymentController extends ApiController
{
    public function __construct(private readonly PaymentService $payments) {}

    /** GET /payments/methods — what the payment-method screen offers. */
    public function methods(): JsonResponse
    {
        return ApiResponse::data([
            'methods' => array_map(
                fn (PaymentMethod $m) => ['id' => $m->value, 'label' => $m->label()],
                PaymentMethod::cases(),
            ),
        ]);
    }

    /**
     * GET /payments/one-off — the things bought once rather than subscribed
     * to, with their prices.
     *
     * Served rather than shipped in the app, exactly as the plan catalogue
     * already is, so a price change is not a release. The app renders
     * `price_label` verbatim.
     */
    public function oneOff(): JsonResponse
    {
        return ApiResponse::data([
            'purchases' => array_values(\App\Services\PlanSettings::oneOffs()),
        ]);
    }

    /** POST /payments/orders — opens an order for a paid plan. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'audience' => ['required', Rule::in(NotificationAudience::values())],
            'plan_id' => ['required', 'string', 'max:40'],
            'method' => ['required', Rule::in(PaymentMethod::values())],
            // Employer plans are per company.
            'organisation_id' => ['nullable', 'string', 'max:40'],
        ]);

        $audience = NotificationAudience::from($validated['audience']);
        $this->assertOwnSide($request, $audience);
        $plan = $this->payments->requirePlan($audience, $validated['plan_id']);

        $organisation = null;
        if ($audience === NotificationAudience::Recruiter && ! ($plan['is_free'] ?? false)) {
            $organisation = $this->planCompany($request, $validated['organisation_id'] ?? null);
        }

        // The price depends on the job seeker's district, so it has to be
        // known — picked from the lists — before a paid plan is sold.
        if ($audience === NotificationAudience::JobSeeker && ! ($plan['is_free'] ?? false)
            && ! \App\Services\PlanPricing::seekerHomeKnown($request->user())) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'home_city' => ['Add your current state and district in your profile (Personal information) first. The plan price depends on where you live.'],
            ]);
        }

        // Charged at the price for where the buyer is — the company for an
        // employer, the home address for a job seeker (see PlanPricing).
        if (! ($plan['is_free'] ?? false)) {
            $plan = $this->payments->requirePlan(
                $audience,
                $validated['plan_id'],
                \App\Services\PlanPricing::forUser($request->user(), $audience, $organisation?->id),
            );
        }

        $order = $this->payments->openOrder(
            $request->user(),
            $audience,
            $plan,
            PaymentMethod::from($validated['method']),
            $organisation,
        );

        return ApiResponse::data([
            'order' => $order->toApi(),
            'checkout' => $this->payments->checkoutFor($order),
        ]);
    }

    /**
     * The company an employer plan is bought for: the one named, else the
     * only one the account has. With several and none named, the employer
     * is asked to choose — a plan posts one company's jobs.
     */
    private function planCompany(Request $request, ?string $organisationId): ?\App\Models\Organisation
    {
        $companies = $request->user()->organisations();

        if ($organisationId !== null && $organisationId !== '') {
            $org = (clone $companies)->find(\App\Support\PublicId::decode('org', $organisationId));
            if ($org === null) {
                abort(403, 'That company does not belong to your account.');
            }

            return $org;
        }

        $all = $companies->get();
        if ($all->count() > 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'organisation_id' => ['Plans are per company. Choose which company this plan is for.'],
            ])->status(422);
        }

        return $all->first();
    }

    /**
     * POST /payments/orders/{order}/confirm — captures the payment and, on
     * success, activates the plan.
     *
     * A failed capture is a 200 with `status: failed`, not an error response:
     * the request itself worked, and the payment screen renders the outcome.
     */
    public function confirm(Request $request, PaymentOrder $order): JsonResponse
    {
        // Scoped by hand rather than by route-model binding: an order id is a
        // plain incrementing integer, so without this any signed-in account
        // could confirm somebody else's payment and be granted their plan.
        abort_if($order->user_id !== $request->user()->id, 404);

        $payload = $request->validate([
            // Whatever the gateway SDK handed back. Free-form because each
            // provider returns a different shape, and the driver — not this
            // controller — is what understands it.
            'gateway_payload' => ['sometimes', 'array'],
        ]);

        $settled = $this->payments->capture($order, $payload['gateway_payload'] ?? []);

        return ApiResponse::data(
            ['order' => $settled->toApi()],
            $settled->status->isOpen() ? null : $settled->status->label(),
        );
    }

    /**
     * POST /payments/orders/{order}/sync — asks Razorpay whether this order
     * was paid after all (QR paid on a phone, payment window closed). Paid →
     * it is settled exactly as confirm would; not paid → left as it is.
     */
    public function sync(Request $request, PaymentOrder $order): JsonResponse
    {
        abort_if($order->user_id !== $request->user()->id, 404);

        try {
            $order = $this->payments->reconcile($order);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
        }

        return ApiResponse::data(
            ['order' => $order->toApi()],
            $order->status->isOpen() ? null : $order->status->label(),
        );
    }

    /** GET /payments/orders — this account's payment history, newest first. */
    public function index(Request $request): JsonResponse
    {
        $orders = PaymentOrder::where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (PaymentOrder $o) => $o->toApi());

        return ApiResponse::data(['orders' => $orders->all()]);
    }
}
