<?php

namespace App\Features\ProviderPayouts;

use App\Features\AdminPayouts\PayoutService;
use App\Models\ProviderPayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProviderPayoutController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.provider-payouts.index', ['payouts' => ProviderPayout::where('provider_id', $request->user()->id)->with('assignment.post')->latest('id')->paginate(15),
            'activePage' => 'payouts', 'pageLabel' => 'Simulated payouts', 'feature' => 'payments']);
    }

    public function show(ProviderPayout $payout)
    {
        Gate::authorize('view', $payout);
        $payout->load(['provider', 'assignment.post', 'payment', 'processor']);

        return view('features.provider-payouts.show', ['payout' => $payout, 'hold' => PayoutService::holdReason($payout), 'activePage' => 'payouts', 'pageLabel' => 'Simulated payout details', 'feature' => 'payments', 'admin' => false]);
    }
}
