<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderCommissionPayment extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'verified_at' => 'datetime'];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(ProviderCommissionObligation::class, 'obligation_id');
    }

    protected function performUpdate(Builder $query)
    {
        if ($this->getOriginal('status') !== 'pending' || $this->isDirty(['obligation_id', 'provider_id', 'reference', 'idempotency_key', 'method', 'amount', 'processing_mode', 'currency']) || ! in_array($this->status, ['succeeded', 'failed', 'cancelled'], true)) {
            throw new \LogicException('Final commission attempts and their source values are immutable.');
        }

        return parent::performUpdate($query);
    }

    public function delete()
    {
        throw new \LogicException('Commission attempt history cannot be deleted.');
    }
}
