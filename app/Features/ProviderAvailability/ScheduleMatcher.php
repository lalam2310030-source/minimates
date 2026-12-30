<?php

namespace App\Features\ProviderAvailability;

use App\Models\BiddingPost;
use Illuminate\Support\Collection;

class ScheduleMatcher
{
    /** Return a public summary only; individual intervals remain private. */
    public function status(BiddingPost $post, Collection $intervals, Collection $unavailableDates): string
    {
        if ($intervals->isEmpty() && $unavailableDates->isEmpty()) {
            return 'Availability not provided';
        }

        if ($unavailableDates->contains('unavailable_date', $post->preferred_date->format('Y-m-d'))) {
            return 'Schedule conflict';
        }

        $working = $intervals->where('weekday', $post->preferred_date->dayOfWeekIso);
        if ($working->isEmpty()) {
            return 'No schedule match for this date';
        }

        if ($post->service_start_time === null || $post->service_end_time === null) {
            return 'Schedule matches (date only)';
        }

        $start = substr($post->service_start_time, 0, 5);
        $end = substr($post->service_end_time, 0, 5);
        foreach ($working as $interval) {
            if (substr($interval->start_time, 0, 5) <= $start && substr($interval->end_time, 0, 5) >= $end) {
                return 'Schedule matches';
            }
        }

        return 'Schedule conflict';
    }
}
