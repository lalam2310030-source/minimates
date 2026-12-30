<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderInvitation extends Model
{
    protected $guarded = [];

    public function post(): BelongsTo
    {
        return $this->belongsTo(BiddingPost::class, 'post_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function displayStatus(): string
    {
        if (in_array($this->status, ['pending', 'accepted'], true) && ! $this->post?->canReceiveBids()) {
            return 'expired';
        }

        return $this->status;
    }
}
