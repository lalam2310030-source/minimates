<?php

namespace App\Features\Reports;

use App\Models\BiddingPost;
use App\Models\User;

class ReportTarget
{
    public static function resolve(User $reporter, string $type, int $id): User|BiddingPost
    {
        abort_unless($reporter->isActive() && in_array($reporter->account_type, ['customer', 'provider'], true), 403);
        if ($type === 'task') {
            abort_unless($reporter->isProvider(), 403);

            return BiddingPost::whereKey($id)->where(function ($q) use ($reporter) {
                $q->where(fn ($available) => $available->available())
                    ->orWhereHas('bids', fn ($bids) => $bids->where('provider_id', $reporter->id));
            })->firstOrFail();
        }
        abort_unless($type === 'user', 422);
        $target = User::findOrFail($id);
        abort_if($target->isAdmin() || $target->id === $reporter->id, 403);
        $related = $reporter->isCustomer() && $target->isProvider()
            ? $target->bids()->whereHas('post', fn ($q) => $q->where('customer_id', $reporter->id))->exists()
            : ($reporter->isProvider() && $target->isCustomer() && $target->biddingPosts()->where(function ($q) use ($reporter) {
                $q->where(fn ($available) => $available->available())->orWhereHas('bids', fn ($bids) => $bids->where('provider_id', $reporter->id));
            })->exists());
        abort_unless($related, 403, 'Report targets must be related to your marketplace activity.');

        return $target;
    }
}
