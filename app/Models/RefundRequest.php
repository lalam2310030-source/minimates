<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RefundRequest extends Model
{
    protected $guarded = ['*'];

    public const STATUSES = ['submitted', 'under_review', 'approved', 'rejected', 'processed'];

    protected function casts(): array
    {
        return ['requested_amount' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(RefundTransaction::class);
    }
}
