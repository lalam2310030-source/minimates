<?php

/*
 * Feature: Auth / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordHashingTest extends TestCase
{
    use RefreshDatabase;

    public function test_plaintext_is_hashed_before_it_reaches_the_database(): void
    {
        $user = User::factory()->create(['password' => 'plain-secret-password']);
        $stored = $user->getRawOriginal('password');

        $this->assertNotSame('plain-secret-password', $stored);
        $this->assertTrue(Hash::check('plain-secret-password', $stored));
        $this->assertDatabaseMissing('users', ['id' => $user->id, 'password' => 'plain-secret-password']);
    }

    public function test_existing_hashes_are_not_hashed_twice(): void
    {
        $hash = Hash::make('existing-password');
        $user = User::factory()->create(['password' => $hash]);

        $this->assertSame($hash, $user->fresh()->getRawOriginal('password'));
        $this->assertTrue(Hash::check('existing-password', $user->fresh()->password));
    }
}
