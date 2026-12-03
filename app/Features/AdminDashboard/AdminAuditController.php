<?php

namespace App\Features\AdminDashboard;

use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAuditController
{
    public function index(Request $request)
    {
        $filters = AdminFilters::read($request, [], [
            'admin_id' => ['nullable', 'integer', 'min:1'], 'action' => ['nullable', 'string', 'max:80'],
            'target_type' => ['nullable', Rule::in(['user', 'bidding_post', 'verification_request', 'report', 'dispute', 'refund_request', 'provider_payout', 'payment', 'commission_policy', 'payment_offer'])], 'target_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = AdminAuditLog::with('admin');
        foreach (['admin_id', 'action', 'target_type', 'target_id'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }

        return view('features.admin-dashboard.audit', ['logs' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString()]);
    }
}
