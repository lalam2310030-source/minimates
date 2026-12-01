<?php

/*
 * Feature: Database seeding.
 * How it works: Keeps seeding empty so normal setup does not insert sample accounts or personal data.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // No account or personal data is seeded into production.
    }
}
