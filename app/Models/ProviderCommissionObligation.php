<?php

namespace App\Models;

use App\Features\Payments\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderCommissionObligation extends Model
{
    protected $guarded = ['*'];

    public const STATUSES = ['not_due', 'due', 'payment_pending', 'paid', 'failed', 'on_hold'];

    public const FINANCIAL_STATUSES = ['open', 'awaiting_commission', 'financially_closed', 'reconciliation_required'];

    protected function casts(): array
    {
        return ['gross_amount' => 'decimal:2', 'commission_amount' => 'decimal:2', 'provider_net_entitlement' => 'decimal:2', 'commission_reversed' => 'decimal:2', 'amount_settled' => 'decimal:2', 'settled_at' => 'datetime', 'first_closed_at' => 'datetime', 'last_reopened_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            if ($record->isDirty(['task_assignment_id', 'accepted_bid_id', 'provider_id', 'customer_id', 'gross_amount', 'commission_bps', 'commission_policy_id', 'commission_amount', 'provider_net_entitlement', 'processing_mode', 'currency'])) {
                throw new \LogicException('Commission agreement snapshots are immutable.');
            }
            if ($record->getOriginal('first_closed_at') && $record->isDirty('first_closed_at')) {
                throw new \LogicException('Original financial closure history must be preserved.');
            }
        });
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ProviderCommissionPayment::class, 'obligation_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(CommissionObligationHistory::class, 'obligation_id');
    }

    public function outstandingCents(): int
    {
        return Money::cents($this->commission_amount) - Money::cents($this->commission_reversed) - Money::cents($this->amount_settled);
    }

    public function getFinancialLabelAttribute(): string
    {
        return match ($this->financial_status) {
            'financially_closed' => 'Finished — Financially Closed',
            'reconciliation_required' => 'Work Completed — Reconciliation Required',
            'awaiting_commission' => 'Work Completed — Commission Due',
            default => 'Work Completed — Awaiting Final Settlement',
        };
    }
}
