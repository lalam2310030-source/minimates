<?php

/*
 * Feature: Booking history / Data model.
 * How it works: Casts recorded booking dates/amounts and relates each record to its customer.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shared data model: Booking. Relationships scope feature queries to their owner. */
class Booking extends Model
{
    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    protected $guarded = ['id'];

    protected $hidden = ['request_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'booking_date' => 'date'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
}
