<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundTransaction extends AppendOnlyFinancialRecord
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'executed_at' => 'datetime'];
    }

    public function refundRequest(): BelongsTo
    {
        return $this->belongsTo(RefundRequest::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
