<?php

/* Feature: Booking requests. Extend existing history without invalidating legacy records. */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('service_catalog_id', 100)->nullable();
            $table->string('service_address', 255)->nullable();
            $table->text('customer_notes')->nullable();
            // Legacy rows have no key. A unique key makes retries of one form idempotent.
            $table->char('request_key', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        // Request details must not be silently discarded on a populated installation.
        if (DB::table('bookings')->where(function ($query) {
            $query->whereNotNull('service_catalog_id')->orWhereNotNull('service_address')
                ->orWhereNotNull('customer_notes')->orWhereNotNull('request_key');
        })->exists()) {
            throw new RuntimeException('Booking request details exist. Export and review them before rolling back.');
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['request_key']);
            $table->dropColumn(['service_catalog_id', 'service_address', 'customer_notes', 'request_key']);
        });
    }
};
