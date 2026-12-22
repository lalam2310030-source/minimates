<?php

namespace App\Features\AdminCommission;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\FinancialLedgerEntry;
use App\Models\ProviderCommissionObligation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommissionManagementController
{
    public function index(Request $request)
    {
        $filters = AdminFilters::read($request, ProviderCommissionObligation::STATUSES, ['financial_status' => ['nullable', Rule::in(ProviderCommissionObligation::FINANCIAL_STATUSES)]]);
        $query = ProviderCommissionObligation::with('provider', 'assignment.post', 'payment');
        if ($request->routeIs('admin.unsettled-assignments')) {
            $query->where('financial_status', '!=', 'financially_closed');
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['financial_status'])) {
            $query->where('financial_status', $filters['financial_status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(fn ($q) => $q->whereRaw("reference LIKE ? ESCAPE '!'", [$term])->orWhereHas('provider', fn ($p) => AdminFilters::search($p, ['name', 'email'], $term)));
        }

        return view('features.admin-commissions.index', ['obligations' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'metrics' => CommissionMetrics::read(), 'statuses' => ProviderCommissionObligation::STATUSES]);
    }

    public function show(Request $request, ProviderCommissionObligation $obligation)
    {
        $request->validate(['attempts_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.admin-commissions.show', ['obligation' => $obligation->load(['provider', 'customer', 'assignment.post', 'payment']),
            'attempts' => $obligation->attempts()->latest('id')->paginate(15, ['*'], 'attempts_page')->withQueryString(),
            'history' => $obligation->history()->latest('id')->paginate(20, ['*'], 'history_page')->withQueryString()]);
    }

    public function wallet(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $ledger = FinancialLedgerEntry::where(fn ($q) => $q->whereIn('account_type', ['commission_income', 'commission_receivable'])->orWhereNotNull('commission_settlement_id'))->latest('id')->paginate(25);

        return view('features.admin-commissions.wallet', ['metrics' => CommissionMetrics::read(), 'ledger' => $ledger]);
    }
}
