<?php

namespace App\Features\Disputes;

use App\Models\Booking;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DisputeContext
{
    public static function resolve(User $user, string $type, int $id, bool $lock = false): array
    {
        abort_unless($user->isActive() && in_array($user->account_type, ['customer', 'provider'], true), 403);
        if ($type === 'booking') {
            $query = Booking::where('customer_id', $user->id);
            if ($lock) {
                $query->lockForUpdate();
            }
            $record = $query->findOrFail($id);
            abort_unless($user->isCustomer(), 403);
            $date = $record->created_at;
            $respondent = null;
            $label = $record->service_name.' · Booking #'.$record->id;
        } else {
            abort_unless($type === 'assignment', 422);
            $query = TaskAssignment::with('post');
            if ($lock) {
                $query->lockForUpdate();
            }
            $record = $query->findOrFail($id);
            $customerId = $record->post->customer_id;
            abort_unless(($user->isCustomer() && $customerId === $user->id) || ($user->isProvider() && $record->provider_id === $user->id), 403);
            if (! in_array($record->status, ['selected', 'acknowledged', 'in_progress', 'completion_submitted', 'completed'], true)) {
                throw ValidationException::withMessages(['service_id' => 'This assignment is not eligible for a service dispute.']);
            }
            $date = $record->completed_at ?? $record->selected_at;
            $respondent = $user->id === $customerId ? $record->provider_id : $customerId;
            $label = $record->post->title.' · Assignment #'.$record->id;
        }
        if (! $date || $date->lt(now()->subDays(180))) {
            throw ValidationException::withMessages(['service_id' => 'New cases must be opened within 180 days of booking creation, assignment selection or its recorded completion.']);
        }

        return ['booking_id' => $type === 'booking' ? $record->id : null, 'task_assignment_id' => $type === 'assignment' ? $record->id : null, 'respondent_id' => $respondent, 'label' => $label];
    }
}
