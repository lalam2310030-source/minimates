<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_assignments', function (Blueprint $table) {
            $table->timestamp('acknowledged_at')->nullable();
            $table->index(['provider_id', 'status', 'selected_at'], 'assignments_provider_state_index');
        });
    }

    public function down(): void
    {
        if (DB::table('task_assignments')->whereNotNull('acknowledged_at')->exists()
            || DB::table('task_assignments')->where('status', 'acknowledged')->exists()) {
            throw new RuntimeException('Acknowledgements exist. Export and review them before rolling back.');
        }
        Schema::table('task_assignments', function (Blueprint $table) {
            $table->dropIndex('assignments_provider_state_index');
            $table->dropColumn('acknowledged_at');
        });
    }
};
