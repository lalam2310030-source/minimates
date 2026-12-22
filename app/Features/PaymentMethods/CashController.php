<?php

namespace App\Features\PaymentMethods;

use App\Features\Payments\CheckoutRequest;
use App\Models\Payment;
use App\Models\RefundRequest;
use Illuminate\Validation\ValidationException;

class CashController
{
    public function arrange(CheckoutRequest $request, Payment $payment, CashService $service)
    {
        if ($request->filled('promo_code')) {
            throw ValidationException::withMessages(['promo_code' => 'Offers do not apply to cash arrangements.']);
        }
        $service->arrange($request->user(), $payment->id);

        return redirect()->route('payments.show', $payment->id)->with('status', 'Cash arrangement recorded. Independent acknowledgements are required; MiniMates has not received funds.');
    }

    public function acknowledge(CashRequest $request, Payment $payment, CashService $service)
    {
        $service->acknowledge($request->user(), $payment->id, $request->validated());

        return back()->with('status', 'Cash position recorded. This is a claimed handover, not independently verified receipt.');
    }

    public function refund(CashRequest $request, RefundRequest $refund, CashService $service)
    {
        $service->acknowledge($request->user(), $refund->payment_id, $request->validated(), $refund->id);

        return back()->with('status', 'Cash-return position recorded. Approval and final admin recording remain separate.');
    }
}
