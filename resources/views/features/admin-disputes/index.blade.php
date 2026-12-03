@extends('layouts.admin')
@section('title', 'Dispute queue')
@section('intro', 'Investigate service cases and record justified outcomes.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Reference, subject or participant', 'priorityFilter' => true])
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Service disputes" tabindex="0"><table class="admin-table">
    <caption>Service cases · filters use submission date</caption><thead><tr><th>Case</th><th>Parties</th><th>Service</th><th>Category / priority</th><th>Status</th><th>Submitted / updated</th></tr></thead><tbody>
    @forelse($disputes as $case)<tr><td><a href="{{ route('admin.disputes.show', $case->id) }}">{{ $case->reference }}</a><small>{{ $case->subject }}</small></td><td>{{ $case->complainant->name }}<small>{{ $case->respondent?->name ?? 'Platform complaint' }}</small></td><td>{{ $case->booking?->service_name ?? $case->assignment?->post?->title }}</td><td>{{ \App\Models\Dispute::CATEGORIES[$case->category] }}<small>{{ ucfirst($case->priority) }}</small></td><td><span class="management-badge {{ $case->status }}">{{ ucfirst(str_replace('_', ' ', $case->status)) }}</span></td><td>{{ $case->submitted_at->format('d M Y, H:i') }}<small>{{ $case->updated_at->format('d M Y, H:i') }}</small></td></tr>
    @empty<tr><td colspan="6" class="admin-empty">No disputes match these filters.</td></tr>@endforelse
    </tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $disputes])
</section>
@endsection
