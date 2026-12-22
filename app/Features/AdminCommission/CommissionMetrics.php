<?php

namespace App\Features\AdminCommission;

use App\Features\AdminFinancialAnalytics\FinancialAnalytics;
use App\Models\ProviderCommissionObligation;
use App\Models\ProviderCommissionPayment;

class CommissionMetrics
{
    public static function read(): array
    {
        $base = ProviderCommissionObligation::query();
        $assessed = FinancialAnalytics::total(clone $base, 'commission_amount');
        $reversed = FinancialAnalytics::total(clone $base, 'commission_reversed');
        $settled = FinancialAnalytics::total(clone $base, 'amount_settled');

        return ['assessed' => $assessed, 'reversed' => $reversed, 'outstanding' => $assessed - $reversed - $settled,
            'pending' => FinancialAnalytics::total(ProviderCommissionPayment::where('status', 'pending'), 'amount'),
            'provider_received' => FinancialAnalytics::total(ProviderCommissionObligation::whereIn('settlement_mechanism', ['provider_simulation', 'admin_simulation']), 'amount_settled'),
            'withheld' => FinancialAnalytics::total(ProviderCommissionObligation::where('settlement_mechanism', 'withholding'), 'amount_settled'),
            'failed' => ProviderCommissionPayment::where('status', 'failed')->count(),
            'closed' => ProviderCommissionObligation::where('financial_status', 'financially_closed')->count(),
            'unsettled' => ProviderCommissionObligation::where('financial_status', '!=', 'financially_closed')->count()];
    }
}
