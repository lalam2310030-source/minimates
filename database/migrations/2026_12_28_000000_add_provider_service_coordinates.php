<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->decimal('service_latitude', 4, 2)->nullable();
            $table->decimal('service_longitude', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn(['service_latitude', 'service_longitude']));
    }
};
