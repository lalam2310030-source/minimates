<?php

/*
 * Feature: Customer profile / Update.
 * How it works: Locks the customer, verifies sensitive changes and commits profile data with upload cleanup on failure.
 */

namespace App\Features\Profile;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Feature: Profile. Coordinate the request flow for this feature; keep persistence in actions and models. */
class UpdateProfile
{
    public function handle(UpdateProfileRequest $request): User
    {
        // Profile step 1: track new and old paths so failed writes can be compensated.
        $newPhoto = null;
        $oldPhoto = null;
        try {
            $user = DB::transaction(function () use ($request, &$newPhoto, &$oldPhoto) {
                // Step 2: lock the customer and verify sensitive changes against the current hash.
                $user = User::where('account_type', 'customer')->lockForUpdate()->findOrFail($request->user()->id);
                $data = $request->validated();
                if (($data['email'] !== $user->email || $request->filled('new_password')) && ! Hash::check($data['current_password'] ?? '', $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'Enter your correct current password to change your email or password.']);
                }
                // Step 3: validate/store the new file before changing the database path.
                $oldPhoto = $user->profile_photo;
                if ($request->hasFile('profile_photo')) {
                    $extension = match ($request->file('profile_photo')->getMimeType()) {
                        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => throw ValidationException::withMessages(['profile_photo' => 'Choose a JPG, PNG or WebP photo.'])
                    };
                    $newPhoto = $request->file('profile_photo')->storeAs('profile-pictures', bin2hex(random_bytes(16)).'.'.$extension, 'public');
                    if (! $newPhoto) {
                        throw new \RuntimeException('Unable to store profile photo.');
                    }
                    $user->profile_photo = $newPhoto;
                } elseif ($request->boolean('remove_photo')) {
                    $user->profile_photo = null;
                }
                // Step 4: write only validated profile attributes; ownership never comes from form input.
                $user->fill(collect($data)->only(['name', 'email', 'phone'])->all());
                if ($request->filled('new_password')) {
                    // Password hashing: assigning through User invokes Auth/Concerns/HashesPasswords.
                    $user->password = $data['new_password'];
                }
                $user->save();

                return $user;
            });
        } catch (\Throwable $e) {
            // Step 5: the database rolls back; remove the new upload and preserve the previous photo.
            if ($newPhoto) {
                Storage::disk('public')->delete($newPhoto);
            }
            if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => 'That email address is already registered.']);
            }
            throw $e;
        }
        // Step 6: remove the superseded photo only after the transaction commits.
        if ($oldPhoto && $oldPhoto !== $user->profile_photo) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return $user;
    }
}
