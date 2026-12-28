<?php

namespace App\Features\Provider;

use Illuminate\Http\Response;

class NearbyRequestController
{
    public function __invoke(NearbyRequestFilter $request, NearbyRequestQuery $discovery): Response
    {
        $filters = $request->validated();
        $tasks = $discovery->forProvider($request->user(), $filters)->paginate(12)->withQueryString();
        // Pass a public projection only, including a rounded distance, into Blade.
        $tasks->through(fn ($task) => [
            'id' => $task->id, 'category' => $task->category,
            'area' => $task->public_service_area ?: 'Configured service area match',
            'budget_min' => $task->budget_min, 'budget_max' => $task->budget_max,
            'preferred_date' => $task->preferred_date->format('d M Y'),
            'distance' => $task->nearby_distance === null ? null : (int) round($task->nearby_distance),
        ]);

        return response()->view('features.provider.nearby', [
            'tasks' => $tasks, 'filters' => $filters, 'categories' => config('tasks.categories'),
            'activePage' => 'nearby', 'pageLabel' => 'Nearby open requests',
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
