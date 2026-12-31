<?php

namespace App\Features\ProviderAvailability;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isProvider() === true;
    }

    public function rules(): array
    {
        return [
            'weekly' => ['required', 'array', 'size:7'],
            'weekly.*' => ['nullable', 'string', 'max:600'],
            'unavailable_dates' => ['nullable', 'string', 'max:1100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $weekly = $this->input('weekly');
            if (is_array($weekly)) {
                foreach (range(1, 7) as $weekday) {
                    if (! array_key_exists($weekday, $weekly)) {
                        $validator->errors()->add('weekly', 'Provide all seven weekday fields, leaving non-working days blank.');
                    }
                }
                foreach ($weekly as $weekday => $text) {
                    if (! in_array((string) $weekday, ['1', '2', '3', '4', '5', '6', '7'], true)) {
                        $validator->errors()->add('weekly', 'An invalid weekday was supplied.');

                        continue;
                    }
                    if (! is_string($text) && $text !== null) {
                        continue;
                    }
                    $previousEnd = null;
                    $intervals = self::parseLines((string) $text);
                    if (count($intervals) > 12) {
                        $validator->errors()->add('weekly.'.$weekday, 'Use no more than 12 intervals per day.');
                    }
                    $ranges = [];
                    foreach ($intervals as $line) {
                        if (! preg_match('/^((?:[01]\d|2[0-3]):[0-5]\d)\s*-\s*((?:[01]\d|2[0-3]):[0-5]\d)$/D', $line, $parts)) {
                            $validator->errors()->add('weekly.'.$weekday, 'Use HH:MM-HH:MM on each line.');

                            continue;
                        }
                        [$start, $end] = [$parts[1], $parts[2]];
                        if ($start >= $end) {
                            $validator->errors()->add('weekly.'.$weekday, 'An interval must end after it starts on the same day.');
                        }
                        $ranges[] = [$start, $end];
                    }
                    usort($ranges, fn ($a, $b) => strcmp($a[0], $b[0]));
                    foreach ($ranges as [$start, $end]) {
                        if ($previousEnd !== null && $start < $previousEnd) {
                            $validator->errors()->add('weekly.'.$weekday, 'Intervals on the same day must not overlap.');
                        }
                        $previousEnd = $end;
                    }
                }
            }
            $dates = self::parseLines(is_string($this->input('unavailable_dates')) ? $this->input('unavailable_dates') : '');
            if (count($dates) > 50) {
                $validator->errors()->add('unavailable_dates', 'Use no more than 50 unavailable dates.');
            }
            if (count($dates) !== count(array_unique($dates))) {
                $validator->errors()->add('unavailable_dates', 'Unavailable dates must be unique.');
            }
            foreach ($dates as $date) {
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Dhaka'));
                if (! $parsed || $parsed->format('Y-m-d') !== $date) {
                    $validator->errors()->add('unavailable_dates', 'Use one valid YYYY-MM-DD date per line.');
                    break;
                }
            }
        }];
    }

    public function intervals(): array
    {
        $rows = [];
        foreach ($this->validated('weekly') as $weekday => $text) {
            foreach (self::parseLines((string) $text) as $line) {
                preg_match('/^((?:[01]\d|2[0-3]):[0-5]\d)\s*-\s*((?:[01]\d|2[0-3]):[0-5]\d)$/D', $line, $times);
                $rows[] = ['weekday' => (int) $weekday, 'start_time' => $times[1], 'end_time' => $times[2]];
            }
        }

        return $rows;
    }

    public function unavailableDates(): array
    {
        return array_map(fn ($date) => ['unavailable_date' => $date], self::parseLines((string) $this->validated('unavailable_dates', '')));
    }

    private static function parseLines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn ($line) => $line !== ''));
    }
}
