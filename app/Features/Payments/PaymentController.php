<?php

namespace App\Features\Payments;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PaymentController
{
    public function index(Request $request)
    {
        $statuses = Payment::STATUSES;
        $filters = AdminFilters::read($request, $statuses);
        $query = Payment::where('customer_id', $request->user()->id)->with(['assignment.post', 'provider']);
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

        return view('features.payments.show', FinanceView::payment($request, $payment) + ['key' => (string) Str::uuid(), 'activePage' => 'payments', 'pageLabel' => 'Simulated checkout', 'feature' => 'payments', 'admin' => false]);
    }

    public function simulate(CheckoutRequest $request, Payment $payment, PaymentService $service)
    {
        $service->attempt($request->user(), $payment->id, $request->validated('idempotency_key'), $request->route('simulationResult') === 'success');

        return redirect()->route('payments.show', $payment->id)->with('status', 'Simulated attempt recorded. This is not a real financial receipt.');
    }
}
