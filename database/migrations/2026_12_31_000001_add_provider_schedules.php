<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bidding_posts', function (Blueprint $table) {
            $table->time('service_start_time')->nullable();
            $table->time('service_end_time')->nullable();
        });

        Schema::create('provider_work_intervals', function (Blueprint $table) {
            $table->id();
            $table->integer('provider_id'); // users.id is signed INT in the existing schema.
            $table->unsignedTinyInteger('weekday'); // ISO 1=Monday ... 7=Sunday.
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
            $table->unique(['provider_id', 'weekday', 'start_time'], 'provider_intervals_start_unique');
            $table->index(['provider_id', 'weekday']);
            $table->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE provider_work_intervals ADD CONSTRAINT provider_work_weekday_valid CHECK (weekday BETWEEN 1 AND 7)');
            DB::statement('ALTER TABLE provider_work_intervals ADD CONSTRAINT provider_work_time_order CHECK (start_time < end_time)');
        }

        Schema::create('provider_unavailable_dates', function (Blueprint $table) {
            $table->id();
            $table->integer('provider_id');
            $table->date('unavailable_date');
            $table->timestamps();
            $table->unique(['provider_id', 'unavailable_date'], 'provider_unavailable_date_unique');
            $table->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('provider_work_intervals')->exists() || DB::table('provider_unavailable_dates')->exists()
            || DB::table('bidding_posts')->whereNotNull('service_start_time')->orWhereNotNull('service_end_time')->exists()) {
            throw new RuntimeException('Schedule or request time data exists. Export and review it before rolling back.');
        }
        Schema::dropIfExists('provider_unavailable_dates');
        Schema::dropIfExists('provider_work_intervals');
        Schema::table('bidding_posts', fn (Blueprint $table) => $table->dropColumn(['service_start_time', 'service_end_time']));
    }
};
