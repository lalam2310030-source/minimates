<?php

namespace App\Features\AdminFinancialAnalytics;

use App\Models\FinancialLedgerEntry;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\ProviderPayout;
use App\Models\RefundRequest;
use Illuminate\Http\Request;

class AdminFinancialController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $monthly = function ($query, $column) {
            $expr = $query->getConnection()->getDriverName() === 'mysql' ? "DATE_FORMAT($column, '%Y-%m')" : "strftime('%Y-%m', $column)";
            $data = $query->where($column, '>=', now()->startOfMonth()->subMonths(11))->where($column, '<', now()->startOfMonth()->addMonth())->selectRaw("$expr as period, COUNT(*) as total")->groupByRaw($expr)->pluck('total', 'period')->all();
            $months = [];
            for ($i = 11; $i >= 0; $i--) {
                $months[now()->startOfMonth()->subMonths($i)->format('Y-m')] = 0;
            }

            return array_replace($months, $data);
        };
        $group = fn ($query) => $query->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        return view('features.admin-financial-analytics.index', ['financialStats' => FinancialAnalytics::metrics(), 'charts' => [
            'Successful simulated collection counts · last 12 months' => $monthly(PaymentTransaction::where('outcome', 'succeeded')->where(fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '<>', 'cash')), 'processed_at'),
            'Claimed cash handover counts - last 12 months' => $monthly(PaymentTransaction::where('payment_method', 'cash')->where('outcome', 'succeeded'), 'processed_at'),
            'Payment obligations by method' => Payment::selectRaw("COALESCE(payment_method, 'legacy') AS method, COUNT(*) AS total")->groupByRaw("COALESCE(payment_method, 'legacy')")->pluck('total', 'method')->all(),
            'Payment obligations by status' => $group(Payment::query()), 'Refund requests by status' => $group(RefundRequest::query()),
            'Simulated payout counts · last 12 months' => $monthly(ProviderPayout::where('status', 'processed'), 'processed_at')],
            'ledger' => FinancialLedgerEntry::latest('id')->paginate(30)]);
    }
}
