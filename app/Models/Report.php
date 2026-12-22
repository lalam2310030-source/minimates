<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    protected $guarded = ['*'];

    public const REASONS = ['suspicious_account' => 'Suspicious account', 'misleading_information' => 'Misleading service information', 'inappropriate_content' => 'Inappropriate task content', 'harassment' => 'Harassment or abusive behavior', 'other' => 'Other platform concern'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function targetPost(): BelongsTo
    {
        return $this->belongsTo(BiddingPost::class, 'target_post_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
