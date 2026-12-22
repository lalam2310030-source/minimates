<?php

namespace Tests\Feature\Disputes;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DisputeMigrationTest extends TestCase
{
    use DisputeFixtures, RefreshDatabase;

    public function test_new_tables_preserve_existing_data_and_lossy_rollback_is_blocked(): void
    {
        $a = $this->ready('completed');
        $migration = require database_path('migrations/2026_12_03_000003_create_dispute_management.php');
        $before = DB::table('task_assignments')->get()->toJson();
        $migration->down();
        $this->assertFalse(Schema::hasTable('disputes'));
        $migration->up();
        $this->assertSame($before, DB::table('task_assignments')->get()->toJson());
        $this->case($a);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_database_refuses_ambiguous_service_contexts(): void
    {
        $case = $this->case();
        $booking = $this->booking($case->complainant);
        $this->expectException(QueryException::class);
        DB::table('disputes')->where('id', $case->id)->update(['booking_id' => $booking->id]);
    }
}
