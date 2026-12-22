<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 40)->unique();
            $t->integer('complainant_id');
            $t->integer('respondent_id')->nullable();
            $t->integer('booking_id')->nullable();
            $t->foreignId('task_assignment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreign('booking_id')->references('id')->on('bookings')->restrictOnDelete();
            $t->foreign('complainant_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreign('respondent_id')->references('id')->on('users')->restrictOnDelete();
            $t->string('category', 40);
            $t->string('subject', 150);
            $t->text('description');
            $t->enum('status', ['submitted', 'under_review', 'awaiting_response', 'decision_pending', 'resolved', 'dismissed', 'escalated'])->default('submitted');
            $t->enum('priority', ['normal', 'high', 'urgent'])->default('normal');
            $t->integer('assigned_admin_id')->nullable();
            $t->integer('response_requested_from')->nullable();
            $t->foreign('assigned_admin_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreign('response_requested_from')->references('id')->on('users')->restrictOnDelete();
            $t->unsignedInteger('version')->default(0);
            $t->timestamp('submitted_at');
            $t->timestamp('resolved_at')->nullable();
            $t->string('resolution_type', 60)->nullable();
            $t->text('resolution_note')->nullable();
            $t->timestamps();
            $t->integer('open_booking_id')->nullable()->storedAs("CASE WHEN status NOT IN ('resolved', 'dismissed') THEN booking_id ELSE NULL END")->unique();
            $t->unsignedBigInteger('open_assignment_id')->nullable()->storedAs("CASE WHEN status NOT IN ('resolved', 'dismissed') THEN task_assignment_id ELSE NULL END")->unique();
            $t->index(['complainant_id', 'status', 'id']);
            $t->index(['respondent_id', 'status', 'id']);
            $t->index(['status', 'priority', 'submitted_at']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_one_service CHECK ((booking_id IS NULL) <> (task_assignment_id IS NULL))');
        } else {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                DB::unprepared('CREATE TRIGGER disputes_context_'.strtolower($operation)." BEFORE $operation ON disputes WHEN (NEW.booking_id IS NULL) = (NEW.task_assignment_id IS NULL) BEGIN SELECT RAISE(ABORT, 'Exactly one service context required'); END");
            }
        }
        Schema::create('dispute_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dispute_id')->constrained()->restrictOnDelete();
            $t->integer('author_id');
            $t->foreign('author_id')->references('id')->on('users')->restrictOnDelete();
            $t->text('message');
            $t->enum('visibility', ['shared', 'internal'])->default('shared');
            $t->timestamps();
            $t->index(['dispute_id', 'visibility', 'id']);
        });
        Schema::create('dispute_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dispute_id')->constrained()->restrictOnDelete();
            $t->integer('uploaded_by');
            $t->foreign('uploaded_by')->references('id')->on('users')->restrictOnDelete();
            $t->string('original_name', 150);
            $t->string('storage_path');
            $t->string('mime_type', 100);
            $t->unsignedInteger('file_size');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['dispute_id', 'id']);
        });
        Schema::create('dispute_status_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dispute_id')->constrained()->restrictOnDelete();
            $t->integer('actor_id');
            $t->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
            $t->string('action', 60);
            $t->string('old_status', 24)->nullable();
            $t->string('new_status', 24);
            $t->text('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['dispute_id', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('disputes')->exists() || DB::table('dispute_messages')->exists() || DB::table('dispute_evidence')->exists() || DB::table('dispute_status_history')->exists()) {
            throw new RuntimeException('Dispute records exist. Preserve and review cases/evidence before rollback.');
        }
        foreach (['dispute_status_history', 'dispute_evidence', 'dispute_messages', 'disputes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
