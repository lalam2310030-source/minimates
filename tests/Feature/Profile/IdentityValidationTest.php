<?php

/* Feature: Profile regression tests. Exercise permitted workflows and reject invalid input. */

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentityValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_rejects_passwords_over_the_bcrypt_byte_limit(): void
    {
        $user = User::factory()->create();
        $password = str_repeat("\u{00E9}", 37);
        $this->actingAs($user)->post('/customer/profile', $user->only(['name', 'email', 'phone']) + [
            'current_password' => 'password', 'new_password' => $password, 'confirm_password' => $password,
        ])->assertSessionHasErrors('new_password');
        $this->assertSame($user->password, $user->fresh()->password);
    }
}
