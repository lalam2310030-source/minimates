<?php

namespace App\Features\AdminRefunds;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\Refunds\FinancialDecisionRequest;
use App\Features\Refunds\RefundService;
use App\Models\AdminAuditLog;
use App\Models\RefundRequest;
use Illuminate\Http\Request;

class AdminRefundController
{
    public function index(Request $request)
    {
        $statuses = RefundRequest::STATUSES;
        $filters = AdminFilters::read($request, $statuses);
        $query = RefundRequest::with(['customer', 'payment']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                $q->whereRaw("reference LIKE ? ESCAPE '!'", [$term])->orWhereHas('customer', fn ($u) => AdminFilters::search($u, ['name', 'email'], $term));
            });
        }

        return view('features.admin-refunds.index', ['refunds' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Request $request, RefundRequest $refund)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.admin-refunds.show', ['refund' => $refund->load(['payment.assignment.post', 'customer', 'dispute', 'reviewer', 'transaction']), 'admin' => true,
            'logs' => AdminAuditLog::with('admin')->where('target_type', 'refund_request')->where('target_id', $refund->id)->orderBy('id')->paginate(15)]);
    }

    public function update(FinancialDecisionRequest $request, RefundRequest $refund, RefundService $service)
    {
        $service->decide($request->user(), $refund->id, $request->route('refundAction'), $request->validated());

        return back()->with('status', 'Simulation Only: refund decision saved. No real money was transferred.');
    }
}
