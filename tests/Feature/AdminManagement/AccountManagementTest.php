<?php

namespace Tests\Feature\AdminManagement;

use App\Features\AdminManagement\AccountManagementService;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use ManagementFixtures, RefreshDatabase;

    public static function roles(): array
    {
        return [['customer', 'customers'], ['provider', 'providers']];
    }

    #[DataProvider('roles')]
    public function test_admin_can_suspend_and_reactivate_with_real_history(string $role, string $segment): void
    {
        $user = User::factory()->create(['account_type' => $role]);
        $admin = $this->admin();
        $this->actingAs($admin)->patch('/admin/'.$segment.'/'.$user->id.'/suspend', $this->decision('active', ['admin_id' => $user->id]))->assertRedirect();
        $this->assertSame('suspended', $user->fresh()->account_status);
        $log = AdminAuditLog::firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertSame($role.'_suspended', $log->action);
        $this->assertSame(['previous_state' => 'active', 'new_state' => 'suspended', 'reason' => $this->decision('active')['reason']], $log->metadata);
        $this->get('/admin/'.$segment.'/'.$user->id)->assertSee('Suspended')->assertSee($log->metadata['reason']);
        $this->patch('/admin/'.$segment.'/'.$user->id.'/suspend', $this->decision('active'))->assertSessionHasErrors('state');
        $this->patch('/admin/'.$segment.'/'.$user->id.'/reactivate', $this->decision('suspended'))->assertRedirect();
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertDatabaseCount('admin_audit_logs', 2);
    }

    public function test_non_admins_and_admin_targets_are_protected_and_reason_confirmation_are_required(): void
    {
        $customer = User::factory()->create();
        foreach (['customer', 'provider'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]))->patch('/admin/customers/'.$customer->id.'/suspend', $this->decision('active'))->assertForbidden();
        }
        $this->actingAs($admin = $this->admin());
        $this->patch('/admin/customers/'.$admin->id.'/suspend', $this->decision('active'))->assertForbidden();
        $this->patch('/admin/providers/'.$customer->id.'/suspend', $this->decision('active'))->assertForbidden();
        foreach ([['reason' => ''], ['reason' => ['array']], ['reason' => str_repeat('x', 1001)], ['confirmed' => false]] as $bad) {
            $this->patchJson('/admin/customers/'.$customer->id.'/suspend', $this->decision('active', $bad))->assertUnprocessable();
        }
        $this->get('/admin/customers/'.$customer->id.'/suspend')->assertStatus(405);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_existing_session_is_revoked_and_all_protected_workflows_are_blocked(): void
    {
        $a = $this->ready('acknowledged');
        foreach (['customer' => $a->post->customer, 'provider' => $a->provider] as $role => $user) {
            $this->actingAs($user);
            $user->newQuery()->whereKey($user->id)->update(['account_status' => 'suspended']);
            $url = $role === 'customer' ? '/customer/dashboard' : '/provider/dashboard';
            $this->getJson($url)->assertForbidden();
            $this->assertGuest();
            $paths = $role === 'customer' ? ['/customer/bookings', '/customer/bidding-posts', '/customer/bidding-posts/'.$a->post_id.'/bids/'.$a->accepted_bid_id.'/accept', '/customer/assignments/'.$a->id.'/confirm-completion']
                : ['/provider/tasks/'.$a->post_id.'/bids', '/provider/assignments/'.$a->id.'/acknowledge', '/provider/assignments/'.$a->id.'/start', '/provider/assignments/'.$a->id.'/progress', '/provider/assignments/'.$a->id.'/completion', '/provider/verification'];
            foreach ($paths as $path) {
                $this->actingAs($user->fresh())->postJson($path, ['version' => 0])->assertForbidden();
            }
            $this->assertSame('acknowledged', $a->fresh()->status);
            $user->forceFill(['account_status' => 'active'])->save();
        }
        $this->assertDatabaseCount('task_assignments', 1);
        $this->assertDatabaseCount('bids', 1);
    }

    public function test_suspended_login_is_rejected_and_reactivation_restores_authentication(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['account_status' => 'suspended'])->save();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get('/')->assertOk();
        $user->forceFill(['account_status' => 'active'])->save();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_audit_failure_rolls_back_account_change(): void
    {
        $user = User::factory()->create();
        AdminAuditLog::creating(fn () => throw new \RuntimeException('Simulated audit failure'));
        try {
            app(AccountManagementService::class)->change($this->admin(), $user->id, 'customer', true, $this->decision('active'));
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated audit failure', $e->getMessage());
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_all_new_mutations_require_csrf_and_admin_monitoring_stays_protected(): void
    {
        $a = $this->assignment();
        $verification = $this->pending($a->provider);
        $report = $this->reportRecord();
        $this->app->instance('env', 'local');
        $this->actingAs($this->admin());
        foreach ([['patch', '/admin/customers/'.$a->post->customer_id.'/suspend'], ['patch', '/admin/customers/'.$a->post->customer_id.'/reactivate'],
            ['patch', '/admin/providers/'.$a->provider_id.'/suspend'], ['patch', '/admin/providers/'.$a->provider_id.'/reactivate'],
            ['post', '/admin/tasks/'.$a->post_id.'/hide'], ['post', '/admin/tasks/'.$a->post_id.'/restore'],
            ['post', '/admin/verification/'.$verification->id.'/approve'], ['post', '/admin/verification/'.$verification->id.'/reject'],
            ['post', '/admin/reports/'.$report->id.'/review'], ['post', '/admin/reports/'.$report->id.'/resolve'], ['post', '/admin/reports/'.$report->id.'/dismiss']] as [$method, $url]) {
            $this->$method($url)->assertStatus(419);
        }
        $this->actingAs($a->provider)->post('/provider/verification')->assertStatus(419);
        $this->actingAs($a->post->customer)->post('/reports')->assertStatus(419);
        $this->app->instance('env', 'testing');
        foreach (['/admin/verification', '/admin/verification/'.$verification->id, '/admin/reports', '/admin/reports/'.$report->id] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_invalid_array_input_can_be_rendered_after_validation_redirect(): void
    {
        $user = User::factory()->create();
        $this->actingAs($this->admin())->from('/admin/customers/'.$user->id)->patch('/admin/customers/'.$user->id.'/suspend', $this->decision('active', ['reason' => ['unexpected']]))->assertSessionHasErrors('reason');
        $this->get('/admin/customers/'.$user->id)->assertOk()->assertSee('Please check the information below.');
        $this->assertSame('active', $user->fresh()->account_status);
    }
}
