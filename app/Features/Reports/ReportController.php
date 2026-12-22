<?php

namespace App\Features\Reports;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.reports.index', ['reports' => Report::where('reporter_id', $request->user()->id)->with(['targetUser', 'targetPost'])->latest('id')->paginate(15)] + $this->layout($request));
    }

    public function create(Request $request)
    {
        $data = $request->validate(['target_type' => ['required', Rule::in(['user', 'task'])], 'target_id' => ['required', 'integer', 'min:1']]);
        $target = ReportTarget::resolve($request->user(), $data['target_type'], $data['target_id']);

        return view('features.reports.create', compact('target', 'data') + $this->layout($request));
    }

    public function store(StoreReportRequest $request)
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data) {
            $identity = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            ReportTarget::resolve($identity, $data['target_type'], $data['target_id']);
            $column = $data['target_type'] === 'user' ? 'target_user_id' : 'target_post_id';
            if (Report::where('reporter_id', $identity->id)->where($column, $data['target_id'])->whereIn('status', ['submitted', 'under_review'])->exists()) {
                throw ValidationException::withMessages(['description' => 'You already have an open report about this target.']);
            }
            $report = new Report;
            $report->forceFill(['reporter_id' => $identity->id, $column => $data['target_id'], 'reason' => $data['reason'], 'description' => $data['description'], 'status' => 'submitted'])->save();
        }, 3);

        return redirect()->route('reports.index')->with('status', 'Report submitted. An administrator will review it; no automatic action is taken against the target.');
    }

    private function layout(Request $request): array
    {
        return ['workspaceLayout' => $request->user()->isProvider() ? 'layouts.provider' : 'layouts.customer', 'activePage' => 'reports', 'pageLabel' => 'My reports', 'feature' => 'admin-management'];
    }
}
