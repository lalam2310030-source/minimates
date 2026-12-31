<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_invitations', function (Blueprint $table) {
            $table->id();
            // Existing user and post identifiers are signed INT.
            $table->integer('post_id');
            $table->integer('provider_id');
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['post_id', 'provider_id']);
            $table->index(['provider_id', 'created_at']);
            $table->foreign('post_id')->references('id')->on('bidding_posts')->restrictOnDelete();
            $table->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('provider_invitations')->exists()) {
            throw new RuntimeException('Invitation history exists. Export and review it before rolling back.');
        }
        Schema::dropIfExists('provider_invitations');
    }
};
