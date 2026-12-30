<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->unique()->constrained('task_assignments')->restrictOnDelete();
            $table->integer('customer_id');
            $table->integer('provider_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment');
            $table->timestamps();
            $table->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['provider_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
