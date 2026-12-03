<?php

namespace App\Features\AdminPayments;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\Payments\FinanceView;
use App\Models\Payment;
use Illuminate\Http\Request;

class AdminPaymentController
{
    public function index(Request $request)
    {
        $statuses = Payment::STATUSES;
        $filters = AdminFilters::read($request, $statuses, ['method' => ['nullable', 'in:cash,digital,card,minipay,legacy']]);
        $query = Payment::with(['customer', 'provider', 'assignment.post']);
        if (! empty($filters['method'])) {
            $filters['method'] === 'legacy' ? $query->whereNull('payment_method') : $query->where('payment_method', $filters['method']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                $q->whereRaw("reference LIKE ? ESCAPE '!'", [$term])->orWhereHas('customer', fn ($u) => AdminFilters::search($u, ['name', 'email'], $term));
            });
        }

        return view('features.admin-payments.index', ['payments' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Request $request, Payment $payment)
    {
        return view('features.admin-payments.show', FinanceView::payment($request, $payment) + ['admin' => true]);
    }
}
