<?php

namespace App\Models;

class PaymentOfferRedemption extends AppendOnlyFinancialRecord
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['discount_amount' => 'decimal:2'];
    }
}
