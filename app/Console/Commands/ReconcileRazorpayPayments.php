<?php

namespace App\Console\Commands;

use App\Http\Controllers\BuyController;
use App\Http\Controllers\PaymentController;
use App\Models\InfoUnlock;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReconcileRazorpayPayments extends Command
{
    protected $signature = 'payments:reconcile {--minutes=5 : Only check pending payments older than N minutes}';

    protected $description = 'Reconcile stuck pending Razorpay payments and refunds against Razorpay APIs';

    public function handle(): int
    {
        $key = (string) config('services.razorpay.key', '');
        $secret = (string) config('services.razorpay.secret', '');
        if ($key === '' || $secret === '') {
            $this->warn('Razorpay API credentials are not configured; skipping reconciliation.');
            return self::SUCCESS;
        }

        $cutoff = now()->subMinutes(max(1, (int) $this->option('minutes')));
        $windowStart = now()->subHours(48);

        $settled = 0;
        $processedCount = 0;
        $maxPerRun = 500;

        // 1. Reconcile pending payments in ID-ordered chunks (prevents head-of-line starvation)
        Payment::where('status', 'pending')
            ->whereNotNull('razorpay_order_id')
            ->whereBetween('created_at', [$windowStart, $cutoff])
            ->chunkById(100, function ($pendingPayments) use (&$settled, &$processedCount, $maxPerRun) {
                foreach ($pendingPayments as $payment) {
                    if ($processedCount >= $maxPerRun) {
                        return false;
                    }
                    $processedCount++;

                    try {
                        $expectedPaise = (int) round(((float) $payment->amount) * 100);
                        $inspection = PaymentController::inspectRazorpayOrderPayments((string) $payment->razorpay_order_id, $expectedPaise);

                        if ($inspection['outcome'] === 'transient') {
                            // Never mark failed on incomplete pagination, timeout, or upstream 5xx
                            continue;
                        }

                        if ($inspection['outcome'] === 'matched') {
                            $captured = $inspection['payment'];
                            DB::transaction(function () use ($payment, $captured, &$settled) {
                                $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
                                if (!$locked || $locked->status !== 'pending') {
                                    return;
                                }

                                $rzpPayId = (string) $captured['id'];
                                if (Payment::where('razorpay_payment_id', $rzpPayId)->where('id', '!=', $locked->id)->exists()) {
                                    return;
                                }

                                $method = (string) ($captured['method'] ?? 'razorpay');
                                $locked->update([
                                    'razorpay_payment_id' => $rzpPayId,
                                    'payment_method' => $method,
                                    'status' => 'success',
                                ]);
                                PaymentController::applyOutcomeToBatchOrders($locked, $method, $rzpPayId, 'success');
                                $settled++;
                            });
                            continue;
                        }

                        if (($inspection['reason'] ?? '') === 'ambiguous_payments_reconciliation_required') {
                            Log::critical('Razorpay reconciliation found multiple captured payments for order', [
                                'payment_id' => $payment->id,
                                'matches' => $inspection['matches'] ?? 0,
                            ]);
                            continue;
                        }

                        if (!empty($inspection['empty_attempts'])) {
                            // Release expired abandoned reservations older than RESERVATION_TTL_MINUTES when zero payments exist
                            if ($payment->created_at && $payment->created_at->lt(now()->subMinutes(PaymentController::RESERVATION_TTL_MINUTES))) {
                                DB::transaction(function () use ($payment, &$settled) {
                                    $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
                                    if (!$locked || $locked->status !== 'pending') {
                                        return;
                                    }
                                    $locked->update(['status' => 'failed']);
                                    foreach (PaymentController::resolveBatchOrders($locked, false) as $ord) {
                                        $lockedOrder = Order::whereKey($ord->id)->lockForUpdate()->first();
                                        if ($lockedOrder && $lockedOrder->payment_status === 'pending' && $lockedOrder->order_status === 'pending') {
                                            $lockedOrder->update([
                                                'payment_status' => 'failed',
                                                'order_status' => 'cancelled',
                                            ]);
                                        }
                                    }
                                    $settled++;
                                });
                            }
                            continue;
                        }

                        if (!empty($inspection['all_failed'])) {
                            DB::transaction(function () use ($payment, &$settled) {
                                $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
                                if (!$locked || $locked->status !== 'pending') {
                                    return;
                                }
                                $locked->update(['status' => 'failed']);
                                PaymentController::applyOutcomeToBatchOrders($locked, $locked->payment_method ?: 'razorpay', $locked->razorpay_payment_id, 'failed');

                                // Cancel expired orders consistently once reservation TTL has elapsed with all attempts failed
                                if ($locked->created_at && $locked->created_at->lt(now()->subMinutes(PaymentController::RESERVATION_TTL_MINUTES))) {
                                    foreach (PaymentController::resolveBatchOrders($locked, false) as $ord) {
                                        $lockedOrder = Order::whereKey($ord->id)->lockForUpdate()->first();
                                        if ($lockedOrder && $lockedOrder->payment_status === 'failed' && $lockedOrder->order_status === 'pending') {
                                            $lockedOrder->update(['order_status' => 'cancelled']);
                                        }
                                    }
                                }
                                $settled++;
                            });
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Razorpay reconciliation check failed', [
                            'payment_id' => $payment->id,
                            'error' => get_class($e),
                        ]);
                    }
                }

                return true;
            });

        // 2. Reconcile stuck refunds (transient/null refund ID recovery + pending refund status polling)
        $refundSettled = 0;
        PaymentRefund::whereIn('status', ['failed_transient', 'pending', 'initiating'])
            ->where('created_at', '>=', now()->subDays(7))
            ->chunkById(100, function ($refundRows) use ($key, $secret, &$refundSettled) {
                foreach ($refundRows as $refundRow) {
                    try {
                        if ($refundRow->status === 'initiating' && $refundRow->updated_at && $refundRow->updated_at->gte(now()->subMinutes(2))) {
                            continue;
                        }

                        if (empty($refundRow->razorpay_refund_id)) {
                            $order = $refundRow->order_id ? Order::find($refundRow->order_id) : null;
                            if ($order) {
                                BuyController::processRefundForOrder($order, $refundRow->reason ?: 'Refund recovery via reconciliation');
                                if (in_array($refundRow->fresh()?->status, ['processed', 'pending', 'failed'], true)) {
                                    $refundSettled++;
                                }
                            }
                            continue;
                        }

                        $res = Http::withBasicAuth($key, $secret)
                            ->timeout(10)
                            ->get('https://api.razorpay.com/v1/refunds/' . urlencode((string) $refundRow->razorpay_refund_id));

                        if (!$res->successful()) {
                            continue;
                        }

                        $remoteStatus = (string) ($res->json('status') ?? '');
                        if (!in_array($remoteStatus, ['processed', 'failed'], true)) {
                            continue;
                        }

                        DB::transaction(function () use ($refundRow, $remoteStatus, &$refundSettled) {
                            $lockedRefund = PaymentRefund::whereKey($refundRow->id)->lockForUpdate()->first();
                            if (!$lockedRefund || $lockedRefund->status === 'processed') {
                                return;
                            }

                            $lockedRefund->update([
                                'status' => $remoteStatus,
                                'active_lock_key' => $remoteStatus === 'failed' ? null : ($lockedRefund->active_lock_key ?: "order:{$lockedRefund->order_id}"),
                                'processed_at' => $remoteStatus === 'processed' ? ($lockedRefund->processed_at ?? now()) : $lockedRefund->processed_at,
                            ]);

                            $lockedOrder = $lockedRefund->order_id ? Order::whereKey($lockedRefund->order_id)->lockForUpdate()->first() : null;
                            if ($lockedOrder && $lockedOrder->payment_status !== 'refunded') {
                                $lockedOrder->update([
                                    'payment_status' => $remoteStatus === 'processed' ? 'refunded' : 'refund_failed',
                                ]);
                            }

                            if ($remoteStatus === 'processed' && $lockedRefund->payment_id) {
                                $lockedPayment = Payment::whereKey($lockedRefund->payment_id)->lockForUpdate()->first();
                                if ($lockedPayment) {
                                    PaymentController::syncParentPaymentRefundState($lockedPayment, $lockedOrder);
                                }
                            }

                            $refundSettled++;
                        });
                    } catch (\Throwable $e) {
                        Log::warning('Razorpay refund reconciliation check failed', [
                            'payment_refund_id' => $refundRow->id,
                            'error' => get_class($e),
                        ]);
                    }
                }
            });

        // 3. Recover cancelled paid orders stuck at refund_initiated with zero active/processed PaymentRefund rows
        Order::where('order_status', 'cancelled')
            ->where('payment_status', 'refund_initiated')
            ->where('payment_method', '!=', 'cod')
            ->where('updated_at', '<=', now()->subMinutes(1))
            ->whereDoesntHave('refunds', fn ($q) => $q->whereIn('status', ['processed', 'pending', 'initiating', 'failed_transient']))
            ->chunkById(100, function ($orphanedRefundOrders) use (&$refundSettled) {
                foreach ($orphanedRefundOrders as $orphanedOrder) {
                    try {
                        BuyController::processRefundForOrder($orphanedOrder, 'Orphaned cancelled-order refund recovery');
                        $latestRefund = PaymentRefund::where('order_id', $orphanedOrder->id)->latest('id')->first();
                        if ($latestRefund && in_array($latestRefund->status, ['processed', 'pending', 'failed'], true)) {
                            $refundSettled++;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Orphaned cancelled-order refund recovery failed', [
                            'order_id' => $orphanedOrder->id,
                            'error' => get_class($e),
                        ]);
                    }
                }
            });

        // 4. Reconcile stuck pending Razorpay InfoUnlock payments
        $unlockSettled = 0;
        InfoUnlock::where('gateway', 'razorpay')
            ->where('payment_status', 'pending')
            ->whereNotNull('gateway_order_id')
            ->whereBetween('created_at', [$windowStart, $cutoff])
            ->chunkById(100, function ($pendingUnlocks) use (&$unlockSettled) {
                foreach ($pendingUnlocks as $unlock) {
                    try {
                        $expectedPaise = (int) round(((float) $unlock->amount) * 100);
                        $expectedCurrency = strtoupper((string) ($unlock->currency ?: 'INR'));
                        $inspection = PaymentController::inspectRazorpayOrderPayments(
                            (string) $unlock->gateway_order_id,
                            $expectedPaise,
                            $expectedCurrency
                        );

                        if ($inspection['outcome'] === 'transient') {
                            continue;
                        }

                        if (($inspection['reason'] ?? '') === 'ambiguous_payments_reconciliation_required') {
                            Log::critical('Razorpay InfoUnlock reconciliation found multiple captured payments for order', [
                                'unlock_id' => $unlock->id,
                                'matches' => $inspection['matches'] ?? 0,
                            ]);
                            continue;
                        }

                        if ($inspection['outcome'] === 'matched') {
                            $captured = $inspection['payment'];
                            DB::transaction(function () use ($unlock, $captured, &$unlockSettled) {
                                $locked = InfoUnlock::whereKey($unlock->id)->lockForUpdate()->first();
                                if (!$locked || $locked->payment_status !== 'pending') {
                                    return;
                                }
                                $rzpPayId = (string) $captured['id'];
                                if (InfoUnlock::where('gateway_payment_id', $rzpPayId)->where('id', '!=', $locked->id)->exists()) {
                                    return;
                                }
                                $locked->update([
                                    'gateway_payment_id' => $rzpPayId,
                                    'payment_method' => (string) ($captured['method'] ?? 'razorpay'),
                                    'payment_status' => 'paid',
                                    'paid_at' => $locked->paid_at ?? now(),
                                ]);
                                $unlockSettled++;
                            });
                        } elseif (!empty($inspection['all_failed'])
                            || (!empty($inspection['empty_attempts']) && $unlock->created_at && $unlock->created_at->lt(now()->subHours(2)))
                        ) {
                            DB::transaction(function () use ($unlock, &$unlockSettled) {
                                $locked = InfoUnlock::whereKey($unlock->id)->lockForUpdate()->first();
                                if ($locked && $locked->payment_status === 'pending') {
                                    $locked->update(['payment_status' => 'failed']);
                                    $unlockSettled++;
                                }
                            });
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Razorpay InfoUnlock reconciliation failed', [
                            'unlock_id' => $unlock->id,
                            'error' => get_class($e),
                        ]);
                    }
                }
            });

        $this->info("Reconciled {$settled} pending Razorpay payment(s), {$refundSettled} refund(s), and {$unlockSettled} info unlock(s).");

        return self::SUCCESS;
    }
}
