<?php

/*
 * Feature: Car services / Schema upgrade.
 * How it works: Adds car categories to bidding requests and blocks rollback if existing rows would lose their category.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bidding_posts', function (Blueprint $table) {
            $table->enum('category', ['cleaning', 'plumbing', 'electrical', 'ac-repair', 'moving', 'beauty', 'car-wash', 'car-repair', 'car-painting'])->change();
        });
    }

    public function down(): void
    {
        if (DB::table('bidding_posts')->whereIn('category', ['car-wash', 'car-repair', 'car-painting'])->exists()) {
            throw new RuntimeException('Car service posts exist. Preserve or reclassify them before rolling back this migration.');
        }

        Schema::table('bidding_posts', function (Blueprint $table) {
            $table->enum('category', ['cleaning', 'plumbing', 'electrical', 'ac-repair', 'moving', 'beauty'])->change();
        });
    }
};
