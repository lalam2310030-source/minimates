<?php

namespace App\Features\Refunds;

use App\Models\Dispute;
use App\Models\Payment;
use App\Models\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RefundController
{
    public function create(Payment $payment)
    {
        Gate::authorize('pay', $payment);
        $payment->load('payout');
        $disputes = Dispute::where('task_assignment_id', $payment->task_assignment_id)->forParticipant(auth()->user())->where('status', 'resolved')->where('resolution_type', 'manual_financial_review')->latest('id')->limit(20)->get();

        return view('features.refunds.create', compact('payment', 'disputes') + ['activePage' => 'payments', 'pageLabel' => 'Simulated refund request', 'feature' => 'payments']);
    }

    public function store(StoreRefundRequest $request, Payment $payment, RefundService $service)
    {
        $refund = $service->request($request->user(), $payment->id, $request->validated());

        return redirect()->route('refunds.show', $refund->id)->with('status', 'Simulation Only: refund request submitted. No simulated refund is executed until separate approval and processing.');
    }

    public function show(Request $request, RefundRequest $refund)
    {
        Gate::authorize('view', $refund);

        return view('features.refunds.show', ['refund' => $refund->load(['payment.assignment.post', 'customer', 'dispute', 'reviewer', 'transaction']),
            'activePage' => 'payments', 'pageLabel' => 'Refund request', 'feature' => 'payments', 'admin' => false]);
    }
}
