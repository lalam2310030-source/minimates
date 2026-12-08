<?php

namespace Tests\Feature\Disputes;

use App\Features\Disputes\DisputeService;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\TaskAssignment;
use App\Models\User;
use Tests\Feature\TaskProgress\ProgressFixtures;

trait DisputeFixtures
{
    use ProgressFixtures;

    private function admin(): User
    {
        return User::factory()->create(['account_type' => 'admin']);
    }

    private function complaint(string $type, int $id, array $extra = []): array
    {
        return array_replace(['service_type' => $type, 'service_id' => $id, 'category' => 'quality', 'subject' => 'Service quality concern', 'description' => 'The agreed service needs a documented review of the original work and supporting facts.'], $extra);
    }

    private function case(?TaskAssignment $assignment = null, bool $provider = false): Dispute
    {
        $assignment ??= $this->ready('in_progress');

        return app(DisputeService::class)->create($provider ? $assignment->provider : $assignment->post->customer, $this->complaint('assignment', $assignment->id));
    }

    private function booking(?User $customer = null): Booking
    {
        return ($customer ?? User::factory()->create())->bookings()->create(['service_name' => 'Recorded plumbing service', 'provider_name' => 'Sample catalog provider', 'amount' => '500.25', 'booking_date' => today()->addDay(), 'status' => 'pending']);
    }

    private function decision(Dispute $dispute, array $extra = []): array
    {
        return array_replace(['expected_version' => $dispute->fresh()->version, 'confirmed' => '1', 'reason' => 'Reviewed the service case and recorded a justified administrative decision.', 'outcome' => 'explanation'], $extra);
    }
}
