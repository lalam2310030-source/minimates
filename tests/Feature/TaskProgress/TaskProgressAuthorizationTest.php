<?php

namespace Tests\Feature\TaskProgress;

use App\Features\TaskProgress\TaskProgressService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskProgressAuthorizationTest extends TestCase
{
    use ProgressFixtures, RefreshDatabase;

    public function test_all_endpoints_block_guests_wrong_roles_and_unrelated_users(): void
    {
        $a = $this->ready('completion_submitted');
        $routes = [
            ['provider.task-progress.show', 'get', 'provider'],
            ['provider.task-progress.start', 'post', 'provider'],
            ['provider.task-progress.update', 'post', 'provider'],
            ['provider.task-progress.completion', 'post', 'provider'],
            ['customer.task-progress.show', 'get', 'customer'],
            ['customer.task-progress.confirm', 'post', 'customer'],
            ['customer.task-progress.revision', 'post', 'customer'],
        ];
        foreach ($routes as [$route, $method]) {
            $this->$method(route($route, $a->id))->assertRedirect(route('login'));
        }
        foreach (['provider', 'customer', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]));
            foreach ($routes as [$route, $method]) {
                $this->$method(route($route, $a->id), ['version' => 2, 'note' => 'An unauthorized change.'])->assertForbidden();
            }
        }
        $this->actingAs($a->provider);
        $this->action($a, 'customer.task-progress.confirm')->assertForbidden();
        $this->actingAs($a->post->customer);
        foreach (['start', 'update', 'completion'] as $action) {
            $this->action($a, 'provider.task-progress.'.$action, ['note' => 'Fake provider progress.'])->assertForbidden();
        }
        $this->assertSame('completion_submitted', $a->fresh()->status);
        $this->assertDatabaseCount('task_progress_updates', 0);
    }

    public function test_service_cannot_bypass_ownership(): void
    {
        $a = $this->ready();
        $this->expectException(AuthorizationException::class);
        app(TaskProgressService::class)->perform(User::factory()->create(['account_type' => 'provider']), $a->id, 'start', 0);
    }

    public function test_mutations_require_post_csrf_version_and_existing_numeric_assignment(): void
    {
        $a = $this->ready();
        $this->actingAs($a->provider);
        $this->get(route('provider.task-progress.start', $a->id))->assertStatus(405);
        foreach ([[], ['version' => -1], ['version' => ['bad']], ['version' => 4294967295]] as $input) {
            $this->post(route('provider.task-progress.start', $a->id), $input)->assertSessionHasErrors('version');
        }
        $this->get('/provider/assignments/no/progress')->assertNotFound();
        $this->post('/provider/assignments/999999/start', ['version' => 0])->assertNotFound();
        $this->app->instance('env', 'local');
        foreach (['start', 'update', 'completion'] as $action) {
            $this->action($a, 'provider.task-progress.'.$action)->assertStatus(419);
        }
        $this->actingAs($a->post->customer);
        foreach (['confirm', 'revision'] as $action) {
            $this->action($a, 'customer.task-progress.'.$action)->assertStatus(419);
        }
    }
}
