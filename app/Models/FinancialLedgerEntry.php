<?php

namespace App\Models;

class FinancialLedgerEntry extends AppendOnlyFinancialRecord
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_at' => 'datetime'];
    }
}
