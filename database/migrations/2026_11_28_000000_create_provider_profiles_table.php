<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_profiles', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->unique();
            $table->string('headline', 150);
            $table->text('bio');
            $table->json('categories');
            $table->string('service_area', 255);
            $table->unsignedTinyInteger('years_experience');
            $table->decimal('hourly_rate', 10, 2)->nullable();
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('provider_profiles')->exists()) {
            throw new RuntimeException('Provider profiles exist. Export and review them before rolling back.');
        }
        Schema::dropIfExists('provider_profiles');
    }
};
