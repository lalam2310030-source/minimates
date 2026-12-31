<?php

namespace App\Models;

class CommissionObligationHistory extends AppendOnlyFinancialRecord
{
    protected $table = 'commission_obligation_history';

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }
}
