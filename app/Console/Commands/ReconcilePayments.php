<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\PaymentOrder;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Settles Razorpay orders that were paid but never confirmed — a QR paid on a
 * phone while the payment window closed, with no webhook arriving either.
 * Asks Razorpay about each open order from the last few days; a paid one is
 * captured (plan started, job post sent) exactly as the browser would have.
 *
 *   php artisan payments:reconcile
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--days=3 : How far back to look}';

    protected $description = 'Settle Razorpay payments that were paid but never confirmed';

    public function handle(PaymentService $payments): int
    {
        $settled = 0;

        PaymentOrder::query()
            ->where('status', PaymentStatus::Created)
            ->where('gateway', 'razorpay')
            ->whereNotNull('gateway_order_id')
            ->where('updated_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
            ->orderBy('id')
            ->each(function (PaymentOrder $order) use ($payments, &$settled) {
                try {
                    if ($payments->reconcile($order)->status === PaymentStatus::Paid) {
                        $settled++;
                        Log::info('[payments] settled by reconcile', ['order' => $order->id]);
                    }
                } catch (\Throwable $e) {
                    Log::warning('[payments] reconcile failed', ['order' => $order->id, 'error' => $e->getMessage()]);
                }
            });

        $this->info("Settled {$settled} order(s).");

        return self::SUCCESS;
    }
}
