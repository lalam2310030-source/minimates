<?php

/*
 * Feature: Shared identity.
 * How it works: Connects authentication, profile and customer relationships; HashesPasswords supplies automatic password hashing.
 */

namespace App\Models;

use App\Features\Auth\Concerns\HashesPasswords;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Shared data model: User. Relationships scope feature queries to their owner. */
class User extends Authenticatable
{
    use HasFactory;
    use HashesPasswords;
    use Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'account_type', 'profile_photo'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['account_status' => 'active'];

    public function isActive(): bool
    {
        return $this->account_status === 'active';
    }

    public function verificationRequests(): HasMany
    {
        return $this->hasMany(ProviderVerificationRequest::class, 'provider_id');
    }

    public function approvedVerification(): HasOne
    {
        return $this->hasOne(ProviderVerificationRequest::class, 'provider_id')->where('status', 'approved')->latestOfMany();
    }

    public function latestVerification(): HasOne
    {
        return $this->hasOne(ProviderVerificationRequest::class, 'provider_id')->latestOfMany();
    }

    public function isCustomer(): bool
    {
        return $this->account_type === 'customer';
    }

    public function isProvider(): bool
    {
        return $this->account_type === 'provider';
    }

    public function isAdmin(): bool
    {
        return $this->account_type === 'admin';
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class, 'provider_id');
    }

    public function selections(): HasMany
    {
        return $this->hasMany(TaskAssignment::class, 'provider_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'provider_id');
    }

    public function providerProfile(): HasOne
    {
        return $this->hasOne(ProviderProfile::class);
    }

    public function workIntervals(): HasMany
    {
        return $this->hasMany(ProviderWorkInterval::class, 'provider_id');
    }

    public function unavailableDates(): HasMany
    {
        return $this->hasMany(ProviderUnavailableDate::class, 'provider_id');
    }

    public function biddingPosts(): HasMany
    {
        return $this->hasMany(BiddingPost::class, 'customer_id');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->profile_photo) {
            return null;
        }
        $name = basename($this->profile_photo);

        return preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $name) ? route('profile.photo', ['filename' => $name]) : null;
    }
}
