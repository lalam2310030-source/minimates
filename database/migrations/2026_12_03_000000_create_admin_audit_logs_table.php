<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->integer('admin_id');
            $table->foreign('admin_id')->references('id')->on('users')->restrictOnDelete();
            $table->string('action', 80);
            $table->string('target_type', 80);
            $table->unsignedBigInteger('target_id');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at', 'id']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('admin_audit_logs')->exists()) {
            throw new RuntimeException('Audit records exist. Export and review them before rollback.');
        }
        Schema::dropIfExists('admin_audit_logs');
    }
};
