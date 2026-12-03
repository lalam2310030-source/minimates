<?php

namespace App\Features\Payments;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\PaymentOffers\OfferService;
use App\Models\Payment;
use App\Models\PaymentOffer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentController
{
    public function index(Request $request)
    {
        $statuses = Payment::STATUSES;
        $filters = AdminFilters::read($request, $statuses, ['method' => ['nullable', 'in:cash,digital,card,minipay,legacy']]);
        $query = Payment::where('customer_id', $request->user()->id)->with(['assignment.post', 'provider']);
        if (! empty($filters['method'])) {
            $filters['method'] === 'legacy' ? $query->whereNull('payment_method') : $query->where('payment_method', $filters['method']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            AdminFilters::search($query, ['reference'], $term);
        }

        return view('features.payments.index', ['payments' => AdminFilters::apply($query, $filters)->paginate(15)->withQueryString(), 'statuses' => $statuses, 'activePage' => 'payments', 'pageLabel' => 'Simulated payment history', 'feature' => 'payments']);
    }

    public function initiate(InitiatePaymentRequest $request, PaymentService $service)
    {
        $payment = $service->initiate($request->user(), (int) $request->validated('assignment_id'));

        return redirect()->route('payments.show', $payment->id)->with('status', 'Simulation Only: payment request prepared. No funds have moved.');
    }

    public function show(Request $request, Payment $payment)
    {
        Gate::authorize('view', $payment);

        $request->validate(['method' => ['nullable', 'in:cash,digital,card,minipay'], 'promo_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/']]);
        $method = $request->query('method', 'digital');
        $quote = null;
        $quoteError = null;
        if ($request->filled('promo_code') && in_array($payment->status, ['pending', 'failed'], true)) {
            try {
                $quote = app(OfferService::class)->quote($payment, $method, $request->query('promo_code'));
            } catch (ValidationException $e) {
                $quoteError = $e->errors()['promo_code'][0];
            }
        }

        return view('features.payments.show', FinanceView::payment($request, $payment) + ['method' => $method, 'quote' => $quote, 'quoteError' => $quoteError, 'offers' => PaymentOffer::where('status', 'active')->where('eligible_method', $method)->where('starts_at', '<=', now())->where('ends_at', '>', now())->limit(10)->get(), 'key' => (string) Str::uuid(), 'activePage' => 'payments', 'pageLabel' => 'Simulated checkout', 'feature' => 'payments', 'admin' => false]);
    }

    public function simulate(CheckoutRequest $request, Payment $payment, PaymentService $service)
    {
        $service->attempt($request->user(), $payment->id, $request->validated('idempotency_key'), $request->route('simulationResult') === 'success', $request->validated('payment_method', 'digital') ?? 'digital', $request->validated('promo_code'));

        return redirect()->route('payments.show', ['payment' => $payment->id, 'method' => $request->validated('payment_method', 'digital') ?? 'digital', 'promo_code' => $request->validated('promo_code')])->with('status', 'Simulated attempt recorded. This is not a real financial receipt.');
    }
}
