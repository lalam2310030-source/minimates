<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->enum('account_status', ['active', 'suspended'])->default('active');
            $t->index(['account_status', 'account_type']);
        });
        Schema::table('bidding_posts', function (Blueprint $t) {
            $t->enum('moderation_status', ['visible', 'hidden'])->default('visible');
            $t->index(['moderation_status', 'status', 'bidding_deadline'], 'posts_moderation_discovery_index');
        });
        Schema::create('provider_verification_requests', function (Blueprint $t) {
            $t->id();
            $t->integer('provider_id');
            $t->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            // Generated unique key enforces one pending request even outside the application.
            $t->integer('pending_provider_id')->nullable()->storedAs("CASE WHEN status = 'pending' THEN provider_id ELSE NULL END")->unique();
            $t->text('professional_details');
            $t->string('evidence_path')->nullable();
            $t->timestamp('submitted_at');
            $t->integer('reviewed_by')->nullable();
            $t->foreign('reviewed_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('decision_reason')->nullable();
            $t->timestamps();
            $t->index(['status', 'submitted_at']);
            $t->index(['provider_id', 'id']);
        });
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->integer('reporter_id');
            $t->foreign('reporter_id')->references('id')->on('users')->restrictOnDelete();
            // Concrete FKs keep allowed targets valid; no user-supplied model class.
            $t->integer('target_user_id')->nullable();
            $t->foreign('target_user_id')->references('id')->on('users')->restrictOnDelete();
            $t->integer('target_post_id')->nullable();
            $t->foreign('target_post_id')->references('id')->on('bidding_posts')->restrictOnDelete();
            $t->string('reason', 60);
            $t->text('description');
            $t->enum('status', ['submitted', 'under_review', 'resolved', 'dismissed'])->default('submitted');
            $t->integer('reviewed_by')->nullable();
            $t->foreign('reviewed_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('resolution_note')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['reporter_id', 'id']);
        });
        // Both supported database engines enforce exactly one supported target.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE reports ADD CONSTRAINT reports_exactly_one_target CHECK ((target_user_id IS NULL) <> (target_post_id IS NULL))');
        } else {
            DB::unprepared("CREATE TRIGGER reports_target_insert BEFORE INSERT ON reports WHEN (NEW.target_user_id IS NULL) = (NEW.target_post_id IS NULL) BEGIN SELECT RAISE(ABORT, 'Exactly one report target required'); END");
            DB::unprepared("CREATE TRIGGER reports_target_update BEFORE UPDATE ON reports WHEN (NEW.target_user_id IS NULL) = (NEW.target_post_id IS NULL) BEGIN SELECT RAISE(ABORT, 'Exactly one report target required'); END");
        }
        Schema::table('admin_audit_logs', fn (Blueprint $t) => $t->index(['action', 'created_at'], 'audit_action_date_index'));
    }

    public function down(): void
    {
        if (DB::table('provider_verification_requests')->exists() || DB::table('reports')->exists()
            || DB::table('users')->where('account_status', 'suspended')->exists()
            || DB::table('bidding_posts')->where('moderation_status', 'hidden')->exists()
            || DB::table('admin_audit_logs')->exists()) {
            throw new RuntimeException('Management data exists. Export and review before rollback.');
        }
        Schema::dropIfExists('reports');
        Schema::dropIfExists('provider_verification_requests');
        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['account_status', 'account_type']);
            $t->dropColumn('account_status');
        });
        Schema::table('bidding_posts', function (Blueprint $t) {
            $t->dropIndex('posts_moderation_discovery_index');
            $t->dropColumn('moderation_status');
        });
        Schema::table('admin_audit_logs', fn (Blueprint $t) => $t->dropIndex('audit_action_date_index'));
    }
};
