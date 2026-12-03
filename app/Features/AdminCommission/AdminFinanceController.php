<?php

namespace App\Features\AdminCommission;

use App\Features\AdminFinancialAnalytics\FinancialAnalytics;
use App\Features\PaymentMethods\CashService;
use App\Features\Refunds\FinancialDecisionRequest;
use App\Models\AdminAuditLog;
use App\Models\CommissionSettlement;
use App\Models\Payment;
use App\Models\PaymentOffer;
use App\Models\PaymentOfferRedemption;
use App\Models\PlatformCommissionSetting;
use App\Models\RefundRequest;
use Illuminate\Http\Request;

class AdminFinanceController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'offers_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'redemptions_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'settlements_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'audit_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $section = $request->route('financeSection');
        $payments = Payment::with(['customer', 'provider', 'assignment.post', 'commissionSettlement'])->when($section === 'cash-payments', fn ($q) => $q->where('payment_method', 'cash'))->when($section === 'minipay', fn ($q) => $q->where('payment_method', 'minipay'))->latest('id')->paginate(15);

        return view('features.admin-finance.index', ['section' => $section, 'payments' => $payments, 'financialStats' => FinancialAnalytics::metrics(),
            'policy' => PlatformCommissionSetting::latest('id')->firstOrFail(), 'policies' => PlatformCommissionSetting::latest('id')->limit(20)->get(),
            'offers' => PaymentOffer::latest('id')->paginate(15, ['*'], 'offers_page'),
            'redemptions' => PaymentOfferRedemption::latest('id')->paginate(20, ['*'], 'redemptions_page'),
            'settlements' => CommissionSettlement::latest('id')->paginate(20, ['*'], 'settlements_page'),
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
