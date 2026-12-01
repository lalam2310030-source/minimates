<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['selected_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function getStateLabelAttribute(): string
    {
        return match ($this->status) {
            'selected' => 'Awaiting Provider Acknowledgement',
            'acknowledged' => 'Provider Acknowledged',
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

    public function acceptedBid(): BelongsTo
    {
        return $this->belongsTo(Bid::class, 'accepted_bid_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }
}
