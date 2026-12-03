<?php

namespace App\Features\AdminCommission;

use App\Features\AdminFinancialAnalytics\FinancialAnalytics;
use App\Features\PaymentMethods\CashMonitoring;
use App\Features\PaymentMethods\CashService;
use App\Features\Refunds\FinancialDecisionRequest;
use App\Models\AdminAuditLog;
use App\Models\CashReconciliation;
use App\Models\CommissionSettlement;
use App\Models\Payment;
use App\Models\PaymentOffer;
use App\Models\PaymentOfferRedemption;
use App\Models\PlatformCommissionSetting;
use App\Models\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminFinanceController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'offers_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'redemptions_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'settlements_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'audit_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'reconciliations_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'cash_state' => ['nullable', Rule::in(CashMonitoring::FILTERS)]]);
        $section = $request->route('financeSection');
        $query = Payment::with(['customer', 'provider', 'assignment.post', 'commissionSettlement', 'cashConfirmations' => fn ($q) => $q->where('scope', 'handover'), 'cashReconciliations' => fn ($q) => $q->where('scope', 'handover')]);
        if ($section === 'cash-payments') {
            CashMonitoring::filter($query->where('payment_method', 'cash'), $request->query('cash_state', 'all') ?? 'all');
        } elseif ($section === 'minipay') {
            $query->where('payment_method', 'minipay');
        }
        $payments = $query->latest('id')->paginate(15)->withQueryString();

        return view('features.admin-finance.index', ['section' => $section, 'payments' => $payments, 'financialStats' => FinancialAnalytics::metrics(),
            'policy' => PlatformCommissionSetting::latest('id')->firstOrFail(), 'policies' => PlatformCommissionSetting::latest('id')->limit(20)->get(),
            'offers' => PaymentOffer::latest('id')->paginate(15, ['*'], 'offers_page'),
            'redemptions' => PaymentOfferRedemption::latest('id')->paginate(20, ['*'], 'redemptions_page'),
            'settlements' => CommissionSettlement::latest('id')->paginate(20, ['*'], 'settlements_page'),
            'reconciliations' => $section === 'cash-payments' ? CashReconciliation::with(['payment.customer', 'payment.provider', 'admin'])->latest('id')->paginate(15, ['*'], 'reconciliations_page')->withQueryString() : null,
            'logs' => AdminAuditLog::whereIn('target_type', ['commission_policy', 'payment_offer', 'payment'])->latest('id')->paginate(20, ['*'], 'audit_page')]);
    }

    public function commission(FinanceConfigRequest $request, FinanceConfigService $service)
    {
        $service->commission($request->user(), $request->validated());

        return back()->with('status', 'Commission policy saved for new proposals only. Existing agreements are unchanged.');
    }

    public function offer(FinanceConfigRequest $request, FinanceConfigService $service, ?PaymentOffer $offer = null)
    {
        $service->offer($request->user(), $offer?->id, $request->route('offerAction'), $request->validated());

        return back()->with('status', 'Offer configuration recorded and audited.');
    }

    public function reconcile(FinancialDecisionRequest $request, Payment $payment, CashService $service)
    {
        $service->reconcile($request->user(), $payment->id, $request->validated());

        return back()->with('status', 'Simulated cash reconciliation recorded with an explanation. This does not verify physical funds.');
    }

    public function reconcileRefund(FinancialDecisionRequest $request, RefundRequest $refund, CashService $service)
    {
        $service->reconcile($request->user(), $refund->payment_id, $request->validated(), $refund->id);

        return back()->with('status', 'Cash-return reconciliation recorded. Separate refund processing is still required.');
    }

    public function settle(FinancialDecisionRequest $request, Payment $payment, CashService $service)
    {
        $service->settle($request->user(), $payment->id, $request->validated());

        return back()->with('status', 'Simulation Only: commission settlement recorded; no actual funds collected.');
    }
}
