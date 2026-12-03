<?php

namespace App\Features\AdminReports;

use App\Features\AdminManagement\ManagementService;
use App\Models\Report;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ReportReviewService
{
    public function change(User $admin, int $id, string $action, array $data): void
    {
        ManagementService::authorize($admin);
        ManagementService::transaction(function () use ($admin, $id, $action, $data) {
            $report = Report::lockForUpdate()->findOrFail($id);
            ManagementService::expect($report->status, $data['expected_status']);
            $next = ['review' => 'under_review', 'resolve' => 'resolved', 'dismiss' => 'dismissed'][$action] ?? null;
            $allowed = ['submitted' => ['under_review', 'dismissed'], 'under_review' => ['resolved', 'dismissed']];
            if (! in_array($next, $allowed[$report->status] ?? [], true)) {
                throw ValidationException::withMessages(['state' => 'This report transition is unavailable. Refresh and review its current state.']);
            }
            $before = $report->status;
            $report->forceFill(['status' => $next, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'resolution_note' => $data['reason']])->save();
            ManagementService::audit($admin, 'report_'.$next, 'report', $report->id, $before, $next, $data['reason']);
        });
    }
}
