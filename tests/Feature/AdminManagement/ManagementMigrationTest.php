<?php

namespace Tests\Feature\AdminManagement;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ManagementMigrationTest extends TestCase
{
    use ManagementFixtures, RefreshDatabase;

    public function test_additive_migration_preserves_legacy_records_and_assigns_safe_defaults(): void
    {
        $a = $this->assignment();
        $migration = require database_path('migrations/2026_12_03_000002_add_admin_management.php');
        $migration->down();
        $tables = ['users', 'bidding_posts', 'bids', 'task_assignments'];
        $snapshots = [];
        foreach ($tables as $table) {
            $columns[$table] = Schema::getColumnListing($table);
            $snapshots[$table] = DB::table($table)->orderBy('id')->get($columns[$table])->toJson();
        }
        $migration->up();
        foreach ($tables as $table) {
            $this->assertSame($snapshots[$table], DB::table($table)->orderBy('id')->get($columns[$table])->toJson());
        }
        $this->assertSame('active', $a->provider->fresh()->account_status);
        $this->assertSame('visible', $a->post->fresh()->moderation_status);
    }

    public function test_lossy_rollback_is_refused_after_management_data_exists(): void
    {
        $this->pending();
        $migration = require database_path('migrations/2026_12_03_000002_add_admin_management.php');
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_report_database_requires_exactly_one_real_target(): void
    {
        $user = User::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('reports')->insert(['reporter_id' => $user->id, 'reason' => 'other', 'description' => 'No supported target']);
    }
}
