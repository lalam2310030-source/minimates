<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispute extends Model
{
    protected $guarded = ['*'];

    public const STATUSES = ['submitted', 'under_review', 'awaiting_response', 'decision_pending', 'resolved', 'dismissed', 'escalated'];

    public const CATEGORIES = ['quality' => 'Service quality', 'delay' => 'Delay or non-attendance', 'communication' => 'Communication', 'scope' => 'Agreed scope', 'cancellation' => 'Cancellation', 'other' => 'Other service concern'];

    public const OUTCOMES = ['explanation' => 'Explanation provided', 'correction_recommended' => 'Correction recommended', 'agreement_recorded' => 'Party agreement recorded', 'insufficient_evidence' => 'Insufficient evidence', 'policy_violation' => 'Policy violation found', 'manual_financial_review' => 'Referred for manual financial review'];

    public const TRANSITIONS = ['review' => ['submitted', 'awaiting_response', 'escalated', 'decision_pending'], 'request-response' => ['under_review'], 'decision-pending' => ['under_review'], 'resolve' => ['decision_pending'], 'dismiss' => ['decision_pending'], 'escalate' => ['under_review']];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'resolved_at' => 'datetime', 'version' => 'integer'];
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['resolved', 'dismissed'], true);
    }

    public function acceptsContributions(): bool
    {
        return in_array($this->status, ['submitted', 'under_review', 'awaiting_response', 'escalated'], true);
    }

    public function scopeForParticipant(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('complainant_id', $user->id)->orWhere('respondent_id', $user->id));
    }

    public function scopeHoldingSettlement(Builder $query): Builder
    {
        return $query->where(fn ($cases) => $cases->whereNotIn('status', ['resolved', 'dismissed'])
            ->orWhere(fn ($review) => $review->where('status', 'resolved')->where('resolution_type', 'manual_financial_review')
                ->whereDoesntHave('financialReviews', fn ($refund) => $refund->whereIn('status', ['processed', 'rejected']))));
    }

    public function financialReviews(): HasMany
    {
        return $this->hasMany(RefundRequest::class, 'dispute_id');
    }

    public function complainant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'complainant_id');
    }

    public function respondent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'respondent_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }

    public function requestedParticipant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'response_requested_from');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DisputeMessage::class);
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(DisputeEvidence::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(DisputeStatusHistory::class);
    }
}
