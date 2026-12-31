<?php

namespace App\Features\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

class FinanceView
{
    public static function payment(Request $request, Payment $payment): array
    {
        $request->validate(['attempts_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'refunds_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'ledger_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $payment->load(['customer', 'provider', 'assignment.post', 'payout']);

        return ['payment' => $payment, 'attempts' => $payment->transactions()->latest('id')->paginate(10, ['*'], 'attempts_page')->withQueryString(),
            'refunds' => $payment->refunds()->latest('id')->paginate(10, ['*'], 'refunds_page')->withQueryString(),
            'ledger' => $payment->ledger()->orderBy('id')->paginate(20, ['*'], 'ledger_page')->withQueryString()];
    }
}
