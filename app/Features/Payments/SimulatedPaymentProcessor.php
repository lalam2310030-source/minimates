<?php

namespace App\Features\Payments;

/** Isolated academic mock. It has no credentials, network calls or gateway callbacks. */
class SimulatedPaymentProcessor
{
    public function outcome(bool $success): string
    {
        return $success ? 'succeeded' : 'failed';
    }
}
