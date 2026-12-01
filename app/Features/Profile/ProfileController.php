<?php

/*
 * Feature: Customer profile.
 * How it works: Renders saved details, delegates verified updates and serves photos through validated filenames.
 */

namespace App\Features\Profile;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Feature: Profile. Coordinate the request flow for this feature; keep persistence in actions and models. */
class ProfileController
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $fields = array_merge(['current_password' => '', 'new_password' => '', 'confirm_password' => ''], $user->only(['name', 'email', 'phone']), collect($request->old())->only(['name', 'email', 'phone'])->all());

        return response()->view('features.profile.edit', compact('user', 'fields') + ['message' => session('status'), 'activePage' => 'profile', 'pageLabel' => 'Edit profile'])->header('Cache-Control', 'no-store');
    }

    public function update(UpdateProfileRequest $request, UpdateProfile $action): RedirectResponse
    {
        $user = $action->handle($request);
        Auth::setUser($user);
        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('status', 'Your profile has been updated successfully.');
    }

    public function photo(string $filename): BinaryFileResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $filename), 404);
        $path = 'profile-pictures/'.$filename;
        abort_unless(Storage::disk('public')->exists($path), 404);

        return response()->file(Storage::disk('public')->path($path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=86400']);
    }
}
