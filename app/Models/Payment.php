<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $guarded = ['*'];

    public const STATUSES = ['pending', 'failed', 'paid', 'partially_refunded', 'refunded'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function payout(): HasOne
    {
        return $this->hasOne(ProviderPayout::class);
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(FinancialLedgerEntry::class);
    }
}
