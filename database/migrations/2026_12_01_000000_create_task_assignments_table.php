<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A composite reference prevents storing another post's bid or provider.
        Schema::table('bids', fn (Blueprint $table) => $table->unique(['id', 'post_id', 'provider_id'], 'bids_selection_identity_unique'));
        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            // Existing MiniMates identity columns are signed INT, not BIGINT.
            $table->integer('post_id')->unique();
            $table->integer('accepted_bid_id')->unique();
            $table->integer('provider_id');
            $table->timestamp('selected_at');
            $table->string('status', 24)->default('selected');
            $table->timestamps();
            $table->foreign('post_id')->references('id')->on('bidding_posts')->restrictOnDelete();
            $table->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['accepted_bid_id', 'post_id', 'provider_id'], 'assignments_bid_identity_foreign')
                ->references(['id', 'post_id', 'provider_id'])->on('bids')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        if (DB::table('task_assignments')->exists()) {
            throw new RuntimeException('Selections exist. Export and review them before rolling back.');
        }
        Schema::dropIfExists('task_assignments');
        Schema::table('bids', fn (Blueprint $table) => $table->dropUnique('bids_selection_identity_unique'));
    }
};
