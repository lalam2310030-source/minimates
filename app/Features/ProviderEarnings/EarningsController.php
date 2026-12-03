<?php

namespace App\Features\ProviderEarnings;

use App\Features\PaymentMethods\CashMonitoring;
use App\Models\Payment;
use App\Models\TaskAssignment;
use Illuminate\Http\Request;

class EarningsController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'cash' => ['nullable', 'in:awaiting']]);
        $query = TaskAssignment::where('provider_id', $request->user()->id)->where('status', 'completed');
        if ($request->query('cash') === 'awaiting') {
            $query->whereIn('id', CashMonitoring::awaitingProvider($request->user()->id)->select('task_assignment_id'));
        }

        return view('features.provider-earnings.index', ['assignments' => $query->with(['post', 'acceptedBid', 'payment.payout', 'payment.commissionSettlement', 'commissionObligation'])->latest('id')->paginate(15)->withQueryString(), 'activePage' => 'earnings', 'pageLabel' => 'Simulated earnings', 'feature' => 'payments']);
    }

    public function show(Request $request, Payment $payment)
    {
        abort_unless($payment->provider_id === $request->user()->id, 403);

        return view('features.provider-earnings.show', ['payment' => $payment->load(['assignment.post', 'customer', 'provider', 'payout', 'refunds', 'cashConfirmations', 'commissionSettlement']), 'activePage' => 'earnings', 'pageLabel' => 'Earnings detail', 'feature' => 'payments']);
    }
}
