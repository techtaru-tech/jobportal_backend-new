<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Models\JobCredit;
use App\Models\PaymentOrder;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A refund, applied: the order is marked refunded and what it bought is
 * taken back (Razorpay refund.processed webhook).
 *
 *  - The watermark-free resume: the entitlement is cleared.
 *  - Job postings: the postings not yet used are withdrawn (the credit is
 *    closed). A posting already live on that credit stays live — it was
 *    published and seen; taking it down is an admin decision, not an
 *    automatic one.
 *
 * Idempotent: a refund reported twice changes nothing the second time.
 */
class PaymentRefunds
{
    /** Refunds the paid order the store knows as [$reference], if there is one. */
    public function refundByReference(string $gateway, string $reference, string $reason): ?PaymentOrder
    {
        $order = PaymentOrder::query()
            ->where('gateway', $gateway)
            ->where('gateway_ref', $reference)
            ->first();

        if ($order === null) {
            return null;
        }

        $this->refund($order, $reason);

        return $order->refresh();
    }

    /**
     * Admin → Payments → Refund: sends the money back through the gateway
     * (the full amount this order was paid — what the buyer paid then, not
     * the plan's price today), then takes back what it bought.
     */
    public function refundNow(PaymentOrder $order, string $reason, ?RazorpayGateway $razorpay = null): PaymentOrder
    {
        if ($order->status !== PaymentStatus::Paid) {
            abort(422, 'Only a paid order can be refunded.');
        }

        if ($order->gateway === 'razorpay') {
            $refundId = ($razorpay ?? app(RazorpayGateway::class))->refund($order);
            $order->forceFill(['meta' => array_merge($order->meta ?? [], ['refund_id' => $refundId])])->save();
        }

        $this->refund($order, $reason);

        return $order->refresh();
    }

    public function refund(PaymentOrder $order, string $reason): void
    {
        if ($order->status !== PaymentStatus::Paid) {
            return;
        }

        DB::transaction(function () use ($order, $reason) {
            $order->fill([
                'status' => PaymentStatus::Refunded,
                'failure_reason' => $reason,
                'meta' => array_merge($order->meta ?? [], [
                    'refunded_paise' => (int) $order->amount_paise,
                    'refunded_at' => now()->toIso8601String(),
                ]),
            ])->save();

            // Job posts the order paid for (a pack, or the employer plan
            // however it was bought) close: what was already posted stays.
            JobCredit::query()
                ->where('payment_order_id', $order->id)
                ->get()
                ->each(fn (JobCredit $credit) => $credit->forceFill([
                    'total' => $credit->used,
                    'expires_at' => now(),
                ])->save());

            $oneOff = PaymentService::oneOffById((string) $order->plan_id);
            if ($oneOff !== null) {
                $order->user()->first()?->candidateProfile()->first()
                    ?->forceFill([$oneOff['grant'] => null])
                    ->save();

                return;
            }

            // A refunded plan ends now; no later paid order means nothing
            // else is keeping it running.
            $laterPaid = PaymentOrder::query()
                ->where('user_id', $order->user_id)
                ->where('audience', $order->audience)
                ->where('status', PaymentStatus::Paid)
                ->where('id', '!=', $order->id)
                ->where('paid_at', '>=', $order->paid_at ?? $order->created_at)
                ->exists();
            if (! $laterPaid) {
                Subscription::query()
                    ->where('user_id', $order->user_id)
                    ->where('audience', $order->audience)
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '>', now())
                    ->update(['expires_at' => now()]);
            }
        });

        Log::info('[payments] order refunded', ['order' => $order->id, 'gateway' => $order->gateway, 'reason' => $reason]);
    }
}
