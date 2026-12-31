<?php

namespace App\Features\AdminDashboard;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Shared, bounded GET filters. All ordering and column names are server controlled. */
class AdminFilters
{
    public static function read(Request $request, array $statuses = [], array $extra = []): array
    {
        return $request->validate(array_merge([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'status' => ['nullable', Rule::in($statuses)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], $extra));
    }

    public static function apply($query, array $filters, string $date = 'created_at')
    {
        if (! empty($filters['from'])) {
            $query->where($date, '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where($date, '<', Carbon::parse($filters['to'])->addDay()->toDateString());
        }

        return $query->orderBy($date, ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')
            ->orderBy('id', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc');
    }

    public static function term(array $filters): ?string
    {
        // Treat SQL wildcard characters literally, identically on SQLite and MariaDB.
        $term = trim($filters['q'] ?? '');

        return $term === '' ? null : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    public static function search($query, array $columns, string $term): void
    {
        $query->where(function ($search) use ($columns, $term) {
            foreach ($columns as $column) {
                $search->orWhereRaw("$column LIKE ? ESCAPE '!'", [$term]);
            }
        });
    }
}
