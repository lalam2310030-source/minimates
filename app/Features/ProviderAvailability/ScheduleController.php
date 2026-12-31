<?php

namespace App\Features\ProviderAvailability;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ScheduleController
{
    public function edit(Request $request): Response
    {
        $weekly = array_fill_keys(range(1, 7), '');
        foreach ($request->user()->workIntervals()->orderBy('weekday')->orderBy('start_time')->get() as $interval) {
            $weekly[$interval->weekday] .= ($weekly[$interval->weekday] === '' ? '' : "\n")
                .substr($interval->start_time, 0, 5).'-'.substr($interval->end_time, 0, 5);
        }
        $dates = $request->user()->unavailableDates()->orderBy('unavailable_date')->pluck('unavailable_date')->implode("\n");

        return response()->view('features.provider-availability.edit', [
            'weekly' => $weekly, 'unavailableDates' => $dates,
            'weekdays' => [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'],
            'activePage' => 'availability', 'pageLabel' => 'Working schedule',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function update(SaveScheduleRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            // Serialize all schedule replacements for this provider on the shared identity row.
            $provider = User::where('account_type', 'provider')->where('account_status', 'active')
                ->lockForUpdate()->findOrFail($request->user()->id);
            $provider->workIntervals()->delete();
            $provider->unavailableDates()->delete();
            $provider->workIntervals()->createMany($request->intervals());
            $provider->unavailableDates()->createMany($request->unavailableDates());
        }, 3);

        return redirect()->route('provider.availability.edit')->with('status', 'Your declared working schedule has been saved.');
    }
}
