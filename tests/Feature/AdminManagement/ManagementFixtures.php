<?php

namespace Tests\Feature\AdminManagement;

use App\Models\ProviderVerificationRequest;
use App\Models\Report;
use App\Models\User;
use Tests\Feature\TaskProgress\ProgressFixtures;

trait ManagementFixtures
{
    use ProgressFixtures;

    private function admin(): User
    {
        return User::factory()->create(['account_type' => 'admin']);
    }

    private function decision(string $state, array $overrides = []): array
    {
        return array_replace(['expected_status' => $state, 'reason' => 'Reviewed the relevant platform policy and recorded this decision.', 'confirmed' => '1'], $overrides);
    }

    private function pending(?User $provider = null): ProviderVerificationRequest
    {
        $provider ??= User::factory()->create(['account_type' => 'provider']);
        $request = new ProviderVerificationRequest;
        $request->forceFill(['provider_id' => $provider->id, 'status' => 'pending', 'submitted_at' => now(), 'professional_details' => 'I have professional plumbing training and four years of household service experience.'])->save();

        return $request;
    }

    private function reportRecord(): Report
    {
        $a = $this->assignment();
        $report = new Report;
        $report->forceFill(['reporter_id' => $a->post->customer_id, 'target_user_id' => $a->provider_id, 'reason' => 'harassment', 'description' => 'Please review the concerning behavior related to this task.', 'status' => 'submitted'])->save();

        return $report;
    }
}
