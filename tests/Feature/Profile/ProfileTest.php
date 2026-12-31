<?php

/*
 * Feature: Profile / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_update_contact_information_and_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/customer/profile')->assertOk()
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false)->assertSee('data-dashboard-backdrop', false);
        $data = ['name' => 'Updated Customer', 'email' => 'updated@example.com', 'phone' => '01812345678'];
        $this->post('/customer/profile', $data)->assertSessionHasErrors('current_password');
        $this->assertNotSame($data['email'], $user->fresh()->email);
        $this->post('/customer/profile', $data + [
            'current_password' => 'password', 'new_password' => 'new-secret-password',
            'confirm_password' => 'new-secret-password',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
        $this->assertSame('updated@example.com', $user->fresh()->email);
        $this->assertTrue(Hash::check('new-secret-password', $user->fresh()->password));
        $this->get('/customer/profile')->assertSee('Updated Customer');
    }

    public function test_photo_upload_replacement_and_removal(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user);
        $data = $user->only(['name', 'email', 'phone']);
        // A real PNG fixture keeps this test independent of the optional GD extension.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aH1sAAAAASUVORK5CYII=');
        $this->post('/customer/profile', $data + [
            'profile_photo' => UploadedFile::fake()->createWithContent('avatar.png', $png),
        ])->assertSessionHasNoErrors();
        $old = $user->fresh()->profile_photo;
        $this->assertNotNull($old);
        Storage::disk('public')->assertExists($old);
        $this->get('/profile-photos/'.basename($old))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->post('/customer/profile', $data + [
            'profile_photo' => UploadedFile::fake()->createWithContent('replacement.png', $png),
        ])->assertSessionHasNoErrors();
        $new = $user->fresh()->profile_photo;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);

        $this->post('/customer/profile', $data + ['remove_photo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->profile_photo);
        Storage::disk('public')->assertMissing($new);
        $this->get('/profile-photos/'.basename($new))->assertNotFound();
    }

    public function test_invalid_photo_and_duplicate_email_preserve_existing_profile(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['profile_photo' => 'profile-pictures/'.str_repeat('a', 32).'.png']);
        Storage::disk('public')->put($user->profile_photo, 'original');
        $other = User::factory()->create();
        $this->actingAs($user)->post('/customer/profile', [
            'name' => $user->name, 'email' => $other->email, 'phone' => $user->phone,
            'profile_photo' => UploadedFile::fake()->createWithContent('avatar.svg', '<svg></svg>'),
        ])->assertSessionHasErrors(['email', 'profile_photo']);
        $this->assertSame($user->email, $user->fresh()->email);
        Storage::disk('public')->assertExists($user->profile_photo);
    }
}
