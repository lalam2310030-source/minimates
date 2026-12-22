<?php

namespace Tests\Feature\TaskAssignment;

use App\Features\BidAcceptance\BidAcceptanceService;
use App\Models\TaskAssignment;
use App\Models\User;

trait AssignmentFixtures
{
    private function assignment(?User $provider = null, string $title = 'Repair kitchen plumbing', string $amount = '950.25'): TaskAssignment
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $provider ??= User::factory()->create(['account_type' => 'provider']);
        $task = $customer->biddingPosts()->create([
            'title' => $title, 'category' => 'plumbing', 'description' => 'Repair the leaking kitchen tap and inspect the pipes.',
            'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000,
            'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(),
        ]);
        $bid = $provider->bids()->create(['post_id' => $task->id, 'amount' => $amount, 'message' => 'I have my own tools and can repair the kitchen tap.', 'status' => 'submitted']);

        return app(BidAcceptanceService::class)->accept($customer, $task->id, $bid->id);
    }
}
