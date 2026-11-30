<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_type', ['customer', 'provider', 'admin'])->change();
        });
    }

    public function down(): void
    {
        // Preserve administrator records; narrowing the enum would lose data.
    }
};
