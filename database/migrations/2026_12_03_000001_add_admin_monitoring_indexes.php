<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'users' => ['account_type', 'created_at', 'id'],
        'bookings' => ['status', 'created_at', 'id'],
        'bidding_posts' => ['status', 'created_at', 'id'],
        'bids' => ['status', 'created_at', 'id'],
        'task_assignments' => ['status', 'selected_at', 'id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $table.'_admin_monitoring_index'));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($table.'_admin_monitoring_index'));
        }
    }
};
