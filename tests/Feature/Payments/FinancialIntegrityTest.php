<?php

namespace Tests\Feature\Payments;

use App\Features\AdminFinancialAnalytics\FinancialAnalytics;
use App\Features\AdminPayouts\PayoutService;
use App\Features\Payments\Money;
use App\Features\Refunds\RefundService;
use App\Models\FinancialLedgerEntry;
use App\Models\PaymentTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialIntegrityTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    public function test_journals_balance_exactly_and_stats_match_simulated_accounting(): void
    {
        $payment = $this->paid('1.00');
        $refund = $this->refund($payment, '0.29');
        $admin = $this->approve($refund);
        app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved'));
        app(PayoutService::class)->process($admin, $payment->payout->id, $this->decision('pending'));
        $operations = FinancialLedgerEntry::all()->groupBy('operation_reference');
        $this->assertCount(3, $operations);
        foreach ($operations as $entries) {
            $this->assertCount(2, $entries);
            $this->assertSame($entries->where('entry_type', 'debit')->sum(fn ($e) => Money::cents($e->amount)), $entries->where('entry_type', 'credit')->sum(fn ($e) => Money::cents($e->amount)));
        }
        $stats = FinancialAnalytics::metrics();
        $this->assertSame(100, $stats['collected']);
        $this->assertSame(29, $stats['refund_total']);
        $this->assertSame(71, $stats['payout_total']);
        $this->assertSame(0, $stats['cash_balance']);
        $this->assertSame(0, $stats['outstanding']);
        $this->actingAs($admin)->get('/admin/financial-analytics')->assertOk()->assertSee('BDT 0.29')->assertSee('BDT 0.71')->assertSee('Simulation Only');
        $this->get('/admin')->assertViewHas('financialStats', fn ($data) => $data['collected'] === 100);
    }

    public function test_money_rejects_floating_point_and_exponents_and_keeps_decimal_precision(): void
    {
        $this->assertSame(29, Money::cents('0.29'));
        $this->assertSame('0.71', Money::decimal(100 - Money::cents('0.29')));
        $this->assertSame(999999999999, Money::cents('9999999999.99'));
        foreach ([0.29, '1e2', '0.001', '-1.00'] as $bad) {
            try {
                Money::cents($bad);
                $this->fail('Invalid money accepted');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_financial_history_cannot_be_edited_or_deleted_through_models(): void
    {
        $this->paid();
        foreach ([PaymentTransaction::firstOrFail(), FinancialLedgerEntry::firstOrFail()] as $record) {
            try {
                $record->forceFill(['amount' => '0.01'])->save();
                $this->fail('History mutated');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
            try {
                $record->delete();
                $this->fail('History deleted');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('cannot be deleted', $e->getMessage());
            }
        }
        $this->assertSame('950.25', PaymentTransaction::firstOrFail()->fresh()->amount);
    }

    public function test_cross_payment_ledger_origins_and_wrong_provider_are_database_rejected(): void
    {
        $first = $this->paid();
        $second = $this->paid();
        try {
            DB::table('financial_ledger_entries')->insert(['operation_reference' => 'FAKE', 'payment_id' => $second->id, 'payment_transaction_id' => $first->transactions()->first()->id, 'account_type' => 'simulated_cash', 'entry_type' => 'debit', 'amount' => '1.00', 'currency' => 'BDT', 'occurred_at' => now()]);
            $this->fail('Mismatched origin accepted');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $this->expectException(QueryException::class);
        DB::table('provider_payouts')->where('payment_id', $first->id)->update(['provider_id' => $second->provider_id]);
    }

    public function test_all_financial_admin_pages_are_protected_and_mutations_require_csrf(): void
    {
        $payment = $this->paid();
        $refund = $this->refund($payment);
        $payout = $payment->payout;
        foreach ([$payment->customer, $payment->provider] as $user) {
            $this->actingAs($user);
            foreach (['/admin/payments', '/admin/payments/'.$payment->id, '/admin/refunds', '/admin/refunds/'.$refund->id, '/admin/payouts', '/admin/payouts/'.$payout->id, '/admin/financial-analytics'] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->admin());
        $this->app->instance('env', 'local');
        foreach (['review', 'approve', 'reject', 'process'] as $action) {
            $this->post('/admin/refunds/'.$refund->id.'/'.$action, $this->decision('submitted'))->assertStatus(419);
            $this->get('/admin/refunds/'.$refund->id.'/'.$action)->assertStatus(405);
        }
        $this->post('/admin/payouts/'.$payout->id.'/process', $this->decision('pending'))->assertStatus(419);
        $this->actingAs($payment->customer)->post('/payments/initiate', ['assignment_id' => $payment->task_assignment_id, 'confirmed' => '1'])->assertStatus(419);
        $this->post('/payments/'.$payment->id.'/simulate-success', [])->assertStatus(419);
        $this->post('/payments/'.$payment->id.'/refund', [])->assertStatus(419);
    }

    public function test_finance_migration_preserves_legacy_records_and_refuses_populated_rollback(): void
    {
        $a = $this->ready('completed');
        $before = $a->fresh()->getRawOriginal();
        $migration = require database_path('migrations/2026_12_03_000004_create_simulated_finance.php');
        $migration->down();
        $migration->up();
        $this->assertSame($before, $a->fresh()->getRawOriginal());
        // Exercise the historical F8.3 schema alone, without newer service fields.
        DB::table('payments')->insert(['reference' => 'SIM-LEGACY-ROLLBACK', 'customer_id' => $a->post->customer_id, 'provider_id' => $a->provider_id, 'accepted_bid_id' => $a->accepted_bid_id, 'task_assignment_id' => $a->id, 'amount' => '950.25']);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
