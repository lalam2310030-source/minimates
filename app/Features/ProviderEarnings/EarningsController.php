<?php

namespace App\Features\ProviderEarnings;

use App\Models\Payment;
use App\Models\TaskAssignment;
use Illuminate\Http\Request;

class EarningsController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.provider-earnings.index', ['assignments' => TaskAssignment::where('provider_id', $request->user()->id)->where('status', 'completed')->with(['post', 'acceptedBid', 'payment.payout', 'payment.commissionSettlement'])->latest('id')->paginate(15), 'activePage' => 'earnings', 'pageLabel' => 'Simulated earnings', 'feature' => 'payments']);
    }

    public function show(Request $request, Payment $payment)
    {
        abort_unless($payment->provider_id === $request->user()->id, 403);

        return view('features.provider-earnings.show', ['payment' => $payment->load(['assignment.post', 'customer', 'provider', 'payout', 'refunds', 'cashConfirmations', 'commissionSettlement']), 'activePage' => 'earnings', 'pageLabel' => 'Earnings detail', 'feature' => 'payments']);
    }
}
