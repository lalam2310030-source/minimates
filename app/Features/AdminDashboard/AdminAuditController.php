<?php

namespace App\Features\AdminDashboard;

use App\Models\AdminAuditLog;
use Illuminate\Http\Request;

class AdminAuditController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.admin-dashboard.audit', ['logs' => AdminAuditLog::with('admin')->latest('id')->paginate(20)]);
    }
}
