<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderProfile extends Model
{
    protected $fillable = ['headline', 'bio', 'categories', 'service_area', 'years_experience', 'hourly_rate'];

    protected $hidden = ['service_latitude', 'service_longitude'];

    protected function casts(): array
    {
        return ['categories' => 'array', 'years_experience' => 'integer', 'hourly_rate' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
