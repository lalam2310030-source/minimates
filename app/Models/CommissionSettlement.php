<?php

namespace App\Models;

class CommissionSettlement extends AppendOnlyFinancialRecord
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
