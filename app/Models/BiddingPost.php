<?php

/*
 * Feature: Bidding posts / Data model.
 * How it works: Defines request fields, date/money casts, customer/offers relationships and edit/reopen eligibility.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shared data model: BiddingPost. Relationships scope feature queries to their owner. */
class BiddingPost extends Model
{
    protected $fillable = ['title', 'category', 'description', 'location', 'budget_min', 'budget_max', 'preferred_date', 'bidding_deadline'];

    protected function casts(): array
    {
        return ['budget_min' => 'decimal:2', 'budget_max' => 'decimal:2', 'preferred_date' => 'date', 'bidding_deadline' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'open')->where('bidding_deadline', '>', now())
            ->whereDate('preferred_date', '>=', today())
            ->whereHas('customer', fn (Builder $customer) => $customer->where('account_type', 'customer'));
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class, 'post_id');
    }

    public function canReceiveBids(): bool
    {
        return $this->status === 'open'
            && $this->bidding_deadline->isFuture()
            && $this->preferred_date->gte(today())
            && $this->customer?->account_type === 'customer';
    }

    public function canEdit(): bool
    {
        return $this->status === 'open' && $this->bidding_deadline->isFuture() && ! $this->bids()->exists();
    }

    /** Bidding posts: reverse a closure only while the original request is still editable. */
    public function canReopen(): bool
    {
        return in_array($this->status, ['closed', 'cancelled'], true)
            && $this->bidding_deadline->isFuture()
            && ! $this->bids()->exists();
    }
}
