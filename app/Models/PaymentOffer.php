<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentOffer extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'first_payment_only' => 'boolean', 'discount_value' => 'decimal:2', 'maximum_discount' => 'decimal:2', 'minimum_order' => 'decimal:2'];
    }
}
