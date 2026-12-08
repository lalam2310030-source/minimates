<?php

namespace App\Features\AdminFinancialAnalytics;

use App\Features\PaymentMethods\CashMonitoring;
use App\Models\CommissionSettlement;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\ProviderPayout;
use App\Models\RefundRequest;
use App\Models\RefundTransaction;
use Illuminate\Database\Eloquent\Builder;

class FinancialAnalytics
{
    public static function centsExpression(Builder $query, string $column): string
    {
        return 'CAST(ROUND('.$column.' * 100, 0) AS '.($query->getConnection()->getDriverName() === 'mysql' ? 'SIGNED' : 'INTEGER').')';
    }

    public static function total(Builder $query, string $column): int
    {
        return (int) $query->selectRaw('COALESCE(SUM('.self::centsExpression($query, $column).'),0) as total')->value('total');
    }

    public static function metrics(): array
    {
        $electronic = fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '<>', 'cash');
        $collected = self::total(PaymentTransaction::where('outcome', 'succeeded')->where($electronic), 'amount');
        $refunded = self::total(RefundTransaction::whereHas('payment', $electronic), 'amount');
        $paidOut = self::total(ProviderPayout::where('status', 'processed'), 'payout_amount');
        $settled = self::total(CommissionSettlement::query(), 'amount');
        $recognized = Payment::whereNotNull('paid_at');
        $commission = self::total(clone $recognized, 'commission_amount') - self::total(clone $recognized, 'commission_reversed');
        $receivable = Payment::where('payment_method', 'cash')->whereNotNull('paid_at')->whereDoesntHave('commissionSettlement');
        $cashCommission = self::total(clone $receivable, 'commission_amount') - self::total(clone $receivable, 'commission_reversed');
        $methods = [];
        foreach (['cash', 'digital', 'card', 'minipay'] as $method) {
            $query = Payment::where('payment_method', $method)->whereNotNull('paid_at');
            $methods[$method] = self::total(clone $query, 'commission_amount') - self::total(clone $query, 'commission_reversed');
        }

        return ['collected' => $collected, 'pending' => Payment::where('status', 'pending')->count(), 'failed' => PaymentTransaction::where('outcome', 'failed')->count(),
            'refund_pending' => RefundRequest::whereIn('status', ['submitted', 'under_review'])->count(), 'refund_approved' => RefundRequest::where('status', 'approved')->count(),
            'refund_total' => $refunded, 'outstanding' => self::total(ProviderPayout::where('status', 'pending'), 'payout_amount'), 'payout_total' => $paidOut, 'cash_balance' => $collected + $settled - $refunded - $paidOut,
            'commission' => $commission, 'commission_receivable' => $cashCommission, 'commission_settled' => $settled, 'commission_collected_simulated' => $commission - $cashCommission,
            'cash_return_total' => self::total(RefundTransaction::whereHas('payment', fn ($q) => $q->where('payment_method', 'cash')), 'amount'),
            'promotion_cost' => self::total(clone $recognized, 'customer_discount_amount') - self::total(clone $recognized, 'promotion_reversed'),
            'cash_acknowledged' => self::total(Payment::where('payment_method', 'cash')->whereNotNull('paid_at'), 'amount'), 'method_commission' => $methods,
            'cash_monitoring' => CashMonitoring::counts()];
    }
}
