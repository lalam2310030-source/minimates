<?php

/*
 * Feature: Database schema / Legacy adoption.
 * How it works: Creates missing tables and upgrades compatible legacy columns while preserving customer records.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $t) {
                $t->integer('id', true);
                $t->string('name', 100);
                $t->string('email', 150)->unique();
                $t->string('phone', 20);
                $t->string('password');
                $t->enum('account_type', ['customer', 'provider']);
                $t->string('profile_photo')->nullable();
                $t->rememberToken();
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent();
            });
        }
        if (! Schema::hasColumn('users', 'profile_photo')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('profile_photo')->nullable());
        }
        if (! Schema::hasColumn('users', 'remember_token')) {
            Schema::table('users', fn (Blueprint $t) => $t->rememberToken());
        }
        if (! Schema::hasTable('bookings')) {
            Schema::create('bookings', function (Blueprint $t) {
                $t->integer('id', true);
                $t->integer('customer_id');
                $t->string('service_name', 150);
                $t->string('provider_name', 100);
                $t->date('booking_date');
                $t->decimal('amount', 10, 2);
                $t->enum('status', ['pending', 'completed', 'cancelled'])->default('pending');
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent();
                $t->foreign('customer_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('bidding_posts')) {
            Schema::create('bidding_posts', function (Blueprint $t) {
                $t->integer('id', true);
                $t->integer('customer_id');
                $t->string('title', 150);
                $t->enum('category', ['cleaning', 'plumbing', 'electrical', 'ac-repair', 'moving', 'beauty']);
                $t->text('description');
                $t->string('location');
                $t->decimal('budget_min', 10, 2);
                $t->decimal('budget_max', 10, 2);
                $t->date('preferred_date');
                $t->dateTime('bidding_deadline');
                $t->enum('status', ['open', 'closed', 'cancelled'])->default('open');
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent();
                $t->index(['customer_id', 'created_at', 'id']);
                $t->index(['status', 'bidding_deadline']);
                $t->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('bids')) {
            Schema::create('bids', function (Blueprint $t) {
                $t->integer('id', true);
                $t->integer('post_id');
                $t->integer('provider_id');
                $t->decimal('amount', 10, 2);
                $t->text('message');
                $t->enum('status', ['submitted', 'withdrawn'])->default('submitted');
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent();
                $t->unique(['post_id', 'provider_id']);
                $t->foreign('post_id')->references('id')->on('bidding_posts')->restrictOnDelete();
                $t->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
        foreach (['users', 'bookings', 'bidding_posts', 'bids'] as $table) {
            if (! Schema::hasColumn($table, 'updated_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->timestamp('updated_at')->nullable());
                DB::table($table)->whereNull('updated_at')->update(['updated_at' => DB::raw('created_at')]);
            }
        }
        if (DB::getDriverName() === 'mysql') {
            foreach (['users', 'bookings', 'bidding_posts', 'bids'] as $table) {
                DB::statement("ALTER TABLE `$table` MODIFY updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
            }
            $checks = ['bidding_posts' => ['chk_post_budget' => 'budget_min > 0 AND budget_max >= budget_min', 'chk_post_dates' => 'DATE(bidding_deadline) <= preferred_date'], 'bids' => ['chk_bid_amount' => 'amount > 0']];
            foreach ($checks as $table => $constraints) {
                foreach ($constraints as $name => $condition) {
                    if (! DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $table)->where('CONSTRAINT_NAME', $name)->exists()) {
                        DB::statement("ALTER TABLE `$table` ADD CONSTRAINT `$name` CHECK ($condition)");
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // This migration adopts existing tables. Rollback must never delete legacy customer data.
    }
};
