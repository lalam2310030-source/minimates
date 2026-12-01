<?php

/* Feature: Booking persistence. Resolve trusted snapshots and deduplicate repeated form submissions. */

namespace App\Features\Booking;

use App\Models\Booking;
use App\Models\User;

class BookingService
{
    public function catalogService(string $id): array
    {
        $service = collect(config('catalog.services'))->firstWhere('id', $id);
        abort_unless($service, 404);

        return $service;
    }

    public function store(User $customer, array $data): Booking
    {
        $service = $this->catalogService($data['service_catalog_id']);

        // Eloquent firstOrCreate recovers a concurrent insert via the database's unique index.
        // Scope the key to the customer so replaying someone else's token cannot expose a record.
        return $customer->bookings()->firstOrCreate([
            'request_key' => hash('sha256', $customer->getKey().':'.$data['submission_token']),
        ], [
            'service_catalog_id' => $service['id'],
            'service_name' => $service['name'],
            'provider_name' => $service['provider'],
            // Copy the trusted price as a decimal string; perform no floating-point arithmetic.
            'amount' => (string) $service['price'],
            'booking_date' => $data['booking_date'],
            'service_address' => $data['service_address'],
            'customer_notes' => $data['customer_notes'] ?? null,
            'status' => 'pending',
        ]);
    }
}
