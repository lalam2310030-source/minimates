<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // F4 already uses VARCHAR(24); all existing states remain valid.
        Schema::table('task_assignments', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completion_submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('progress_version')->default(0);
        });
        Schema::create('task_progress_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_assignment_id')->constrained()->restrictOnDelete();
            $table->integer('provider_id');
            $table->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            $table->text('message');
            $table->timestamps();
            $table->index(['task_assignment_id', 'id']);
        });
        Schema::create('task_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_assignment_id')->constrained()->restrictOnDelete();
            $table->integer('actor_id');
            $table->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->string('old_status', 24);
            $table->string('new_status', 24);
            $table->text('note')->nullable();
            $table->foreignId('task_progress_update_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['task_assignment_id', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('task_status_history')->exists() || DB::table('task_progress_updates')->exists()
            || DB::table('task_assignments')->whereNotNull('started_at')->exists()
            || DB::table('task_assignments')->whereNotNull('completion_submitted_at')->exists()
            || DB::table('task_assignments')->whereNotNull('completed_at')->exists()
            || DB::table('task_assignments')->where('progress_version', '>', 0)->exists()
            || DB::table('task_assignments')->whereIn('status', ['in_progress', 'completion_submitted', 'completed'])->exists()) {
            throw new RuntimeException('Progress records exist. Export and review them before rolling back.');
        }
        Schema::dropIfExists('task_status_history');
        Schema::dropIfExists('task_progress_updates');
        Schema::table('task_assignments', fn (Blueprint $table) => $table->dropColumn(['started_at', 'completion_submitted_at', 'completed_at', 'progress_version']));
    }
};
