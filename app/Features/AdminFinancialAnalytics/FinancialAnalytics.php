<?php

namespace App\Features\AdminFinancialAnalytics;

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
        $collected = self::total(PaymentTransaction::where('outcome', 'succeeded'), 'amount');
        $refunded = self::total(RefundTransaction::query(), 'amount');
        $paidOut = self::total(ProviderPayout::where('status', 'processed'), 'payout_amount');

        return ['collected' => $collected, 'pending' => Payment::where('status', 'pending')->count(), 'failed' => PaymentTransaction::where('outcome', 'failed')->count(),
            'refund_pending' => RefundRequest::whereIn('status', ['submitted', 'under_review'])->count(), 'refund_approved' => RefundRequest::where('status', 'approved')->count(),
            'refund_total' => $refunded, 'outstanding' => self::total(ProviderPayout::where('status', 'pending'), 'payout_amount'), 'payout_total' => $paidOut, 'cash_balance' => $collected - $refunded - $paidOut];
    }
}
