<?php

namespace App\Features\Payments;

use Illuminate\Validation\ValidationException;

class Money
{
    public static function cents(mixed $value): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', (string) $value, $matches)) {
            throw ValidationException::withMessages(['amount' => 'Use a valid BDT amount with at most two decimal places.']);
        }

        return ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    public static function decimal(int $cents): string
    {
        if ($cents < 0 || $cents > 999999999999) {
            throw new \LogicException('Amount is outside the supported BDT range.');
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(mixed $value): string
    {
        return self::displayCents(self::cents($value));
    }

    public static function displayCents(int $cents): string
    {
        if ($cents < 0) {
            throw new \LogicException('Negative simulation balance.');
        }

        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) intdiv($cents, 100));

        return 'BDT '.$whole.'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
