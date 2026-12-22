<?php

/*
 * Feature: Provider offers / Data model.
 * How it works: Defines stored proposals, relationships, and withdrawal eligibility.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Shared data model: Bid. Relationships scope feature queries to their owner. */
class Bid extends Model
{
    protected $guarded = ['id'];

    public function selectedAssignment(): HasOne
    {
        return $this->hasOne(TaskAssignment::class, 'accepted_bid_id');
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(BiddingPost::class, 'post_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function canWithdraw(): bool
    {
        // Explicit submitted/open checks also deny any future accepted/assigned statuses.
        return $this->status === 'submitted' && ($this->post?->canReceiveBids() ?? false);
    }

    public function getSelectionLabelAttribute(): string
    {
        if ($this->post?->selection?->accepted_bid_id === $this->id) {
            return 'Accepted';
        }

        return $this->status === 'submitted' && $this->post?->selection ? 'Not Selected' : ucfirst($this->status);
    }
}
