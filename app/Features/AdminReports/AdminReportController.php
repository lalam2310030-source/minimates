<?php

namespace App\Features\AdminReports;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\AdminManagement\ManagementRequest;
use App\Models\AdminAuditLog;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminReportController
{
    public function index(Request $request)
    {
        $statuses = ['submitted', 'under_review', 'resolved', 'dismissed'];
        $filters = AdminFilters::read($request, $statuses, ['target_type' => ['nullable', Rule::in(['user', 'task'])]]);
        $query = Report::with(['reporter', 'targetUser', 'targetPost', 'reviewer']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['target_type'])) {
            $query->whereNotNull($filters['target_type'] === 'user' ? 'target_user_id' : 'target_post_id');
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                $q->whereRaw("reason LIKE ? ESCAPE '!'", [$term])->orWhereHas('reporter', fn ($user) => AdminFilters::search($user, ['name', 'email'], $term));
            });
        }

        return view('features.admin-reports.index', ['reports' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Request $request, Report $report)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.admin-reports.show', ['report' => $report->load(['reporter', 'targetUser', 'targetPost', 'reviewer']),
            'history' => AdminAuditLog::with('admin')->where('target_type', 'report')->where('target_id', $report->id)->orderBy('id')->paginate(15)]);
    }

    public function update(ManagementRequest $request, Report $report, ReportReviewService $service)
    {
        $service->change($request->user(), $report->id, $request->route('reportAction'), $request->validated());

        return back()->with('status', 'Report decision recorded. Any account or task action must be taken separately.');
    }
}
