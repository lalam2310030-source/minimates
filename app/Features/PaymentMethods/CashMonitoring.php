<?php

namespace App\Features\PaymentMethods;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

class CashMonitoring
{
    public const FILTERS = ['all', 'pending', 'matching', 'conflicting', 'reconciled'];

    public static function awaitingProvider(int $providerId): Builder
    {
        return Payment::where('provider_id', $providerId)->where('payment_method', 'cash')->where('status', 'pending_cash_confirmation')
            ->whereDoesntHave('cashConfirmations', fn ($q) => $q->where('scope', 'handover')->where('party', 'provider'));
    }

    public static function filter(Builder $query, string $state): Builder
    {
        $disputed = fn ($q) => $q->where('scope', 'handover')->where('position', 'disputed');
        $reconciled = fn ($q) => $q->where('scope', 'handover');

        return match ($state) {
            'pending' => $query->where('status', 'pending_cash_confirmation')->whereDoesntHave('cashConfirmations', $disputed),
            'matching' => $query->whereHas('cashConfirmations', fn ($q) => $q->where('scope', 'handover')->where('party', 'customer')->where('position', 'acknowledged'))
                ->whereHas('cashConfirmations', fn ($q) => $q->where('scope', 'handover')->where('party', 'provider')->where('position', 'acknowledged')),
            'conflicting' => $query->where('status', 'pending_cash_confirmation')->whereHas('cashConfirmations', $disputed)->whereDoesntHave('cashReconciliations', $reconciled),
            'reconciled' => $query->whereHas('cashReconciliations', $reconciled),
            default => $query,
        };
    }

    public static function counts(): array
    {
        $base = Payment::where('payment_method', 'cash');
        $counts = [];
        foreach (array_diff(self::FILTERS, ['all']) as $state) {
            $counts[$state] = self::filter(clone $base, $state)->count();
        }

        return $counts;
    }
}
