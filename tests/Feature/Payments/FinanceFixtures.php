<?php

namespace Tests\Feature\Payments;

use App\Features\Payments\PaymentService;
use App\Features\Refunds\RefundService;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\TaskProgress\ProgressFixtures;

trait FinanceFixtures
{
    use ProgressFixtures;

    private function admin(): User
    {
        return User::factory()->create(['account_type' => 'admin']);
    }

    private function paid(string $amount = '950.25'): Payment
    {
        $a = $this->ready('completed');
        $a->acceptedBid->forceFill(['amount' => $amount])->save();
        $payment = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        app(PaymentService::class)->attempt($a->post->customer, $payment->id, (string) Str::uuid(), true);

        return $payment->fresh();
    }

    private function refund(Payment $payment, string $amount = '100.00', array $extra = []): RefundRequest
    {
        return app(RefundService::class)->request($payment->customer, $payment->id, array_replace(['requested_amount' => $amount, 'reason' => 'Please review a justified simulation refund request for this completed service.'], $extra));
    }

    private function decision(string $status, array $extra = []): array
    {
        return array_replace(['expected_status' => $status, 'confirmed' => '1', 'reason' => 'Reviewed the academic simulation records and confirmed this accounting decision.'], $extra);
    }

    private function approve(RefundRequest $refund, ?User $admin = null): User
    {
        $admin ??= $this->admin();
        $service = app(RefundService::class);
        $service->decide($admin, $refund->id, 'review', $this->decision('submitted'));
        $service->decide($admin, $refund->id, 'approve', $this->decision('under_review'));

        return $admin;
    }
}
