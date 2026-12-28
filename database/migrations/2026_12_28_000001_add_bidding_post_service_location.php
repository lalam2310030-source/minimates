<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bidding_posts', function (Blueprint $table) {
            $table->string('public_service_area', 255)->nullable();
            $table->decimal('service_latitude', 9, 6)->nullable();
            $table->decimal('service_longitude', 9, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bidding_posts', fn (Blueprint $table) => $table->dropColumn(['public_service_area', 'service_latitude', 'service_longitude']));
    }
};
