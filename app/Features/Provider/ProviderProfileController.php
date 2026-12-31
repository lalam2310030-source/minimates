<?php

namespace App\Features\Provider;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProviderProfileController
{
    public function edit(Request $request): Response
    {
        return response()->view('features.provider.profile', [
            'user' => $request->user(), 'profile' => $request->user()->providerProfile,
            'reviews' => $request->user()->reviews()->with('customer')->latest()->take(5)->get(),
            'reviewCount' => $request->user()->reviews()->count(),
            'ratingAverage' => $request->user()->reviews()->avg('rating'),
            'categories' => config('tasks.categories'), 'activePage' => 'profile', 'pageLabel' => 'Professional profile',
        ])->header('Cache-Control', 'no-store');
    }

    public function update(UpdateProviderProfileRequest $request): RedirectResponse
    {
        $user = DB::transaction(function () use ($request) {
            // Lock the shared identity so simultaneous first saves cannot create two profiles.
            $user = User::where('account_type', 'provider')->lockForUpdate()->findOrFail($request->user()->id);
            $data = $request->validated();
            $user->fill(collect($data)->only(['name', 'phone'])->all())->save();
            $profile = $user->providerProfile()->firstOrNew();
            $profile->fill(collect($data)->except(['name', 'phone', 'service_latitude', 'service_longitude'])->all());
            // Coordinates can only be changed through this owner's validated profile flow.
            foreach (['service_latitude', 'service_longitude'] as $coordinate) {
                if (array_key_exists($coordinate, $data)) {
                    $profile->{$coordinate} = $data[$coordinate] === null ? null : round((float) $data[$coordinate], 2);
                }
            }
            $user->providerProfile()->save($profile);

            return $user;
        });
        Auth::setUser($user);

        return redirect()->route('provider.profile.edit')->with('status', 'Your professional profile has been saved.');
    }
}
