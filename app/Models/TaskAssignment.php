<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TaskAssignment extends Model
{
    public function commissionObligation(): HasOne
    {
        return $this->hasOne(ProviderCommissionObligation::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['selected_at' => 'datetime', 'acknowledged_at' => 'datetime', 'started_at' => 'datetime',
            'completion_submitted_at' => 'datetime', 'completed_at' => 'datetime', 'progress_version' => 'integer'];
    }

    public function getStateLabelAttribute(): string
    {
        return match ($this->status) {
            'selected' => 'Awaiting Provider Acknowledgement',
            'acknowledged' => 'Provider Acknowledged',
            'in_progress' => 'In Progress',
            'completion_submitted' => 'Awaiting Customer Confirmation',
            'completed' => 'Completed',
            default => ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    public function canAcknowledge(): bool
    {
        return $this->status === 'selected' && $this->acknowledged_at === null
            && $this->post?->status === 'closed'
            && $this->acceptedBid?->status === 'submitted'
            && $this->acceptedBid?->post_id === $this->post_id
            && $this->acceptedBid?->provider_id === $this->provider_id
            && $this->provider?->account_type === 'provider'
            && $this->post?->customer?->account_type === 'customer';
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(BiddingPost::class, 'post_id');
    }

    public function progressUpdates(): HasMany
    {
        return $this->hasMany(TaskProgressUpdate::class)->orderBy('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class)->orderBy('id');
    }

    public function acceptedBid(): BelongsTo
    {
        return $this->belongsTo(Bid::class, 'accepted_bid_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'assignment_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'assignment_id');
    }
}
