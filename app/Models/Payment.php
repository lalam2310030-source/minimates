<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (self $payment) {
            if ($payment->isDirty(['amount', 'customer_id', 'provider_id', 'task_assignment_id', 'accepted_bid_id', 'commission_policy_id', 'commission_bps', 'commission_amount', 'provider_net_entitlement', 'snapshot_version'])) {
                throw new \LogicException('Agreed financial snapshots are immutable.');
            }
            if ($payment->getOriginal('paid_at') && $payment->isDirty(['payment_method', 'customer_discount_amount', 'customer_payable_amount', 'applied_offer_id', 'offer_funding_source', 'paid_at'])) {
                throw new \LogicException('Successful checkout snapshots are immutable.');
            }
        });
    }

    public const STATUSES = ['pending', 'failed', 'paid', 'partially_refunded', 'refunded', 'pending_cash_confirmation', 'cash_acknowledged'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'paid_at' => 'datetime', 'commission_amount' => 'decimal:2', 'customer_discount_amount' => 'decimal:2', 'customer_payable_amount' => 'decimal:2', 'provider_net_entitlement' => 'decimal:2', 'commission_reversed' => 'decimal:2', 'promotion_reversed' => 'decimal:2', 'provider_reversed' => 'decimal:2'];
    }

    public function cashConfirmations(): HasMany
    {
        return $this->hasMany(CashPaymentConfirmation::class);
    }

    public function commissionSettlement(): HasOne
    {
        return $this->hasOne(CommissionSettlement::class);
    }

    public function cashReconciliations(): HasMany
    {
        return $this->hasMany(CashReconciliation::class);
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
