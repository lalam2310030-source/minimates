<?php

namespace App\Features\AdminManagement;

use App\Models\AdminAuditLog;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ManagementService
{
    public static function transaction(Closure $operation): mixed
    {
        try {
            return DB::transaction($operation, 3);
        } catch (QueryException $exception) {
            Log::error('Administrative decision failed to commit.', ['exception_class' => $exception::class]);
            throw ValidationException::withMessages(['operation' => 'The decision could not be saved. Refresh and try again.']);
        }
    }

    public static function authorize(User $actor): void
    {
        Gate::forUser($actor)->authorize('manage-platform');
        abort_unless(User::whereKey($actor->id)->where('account_type', 'admin')->exists(), 403);
    }

    public static function expect(string $actual, string $expected): void
    {
        if ($actual !== $expected) {
            throw ValidationException::withMessages(['state' => 'This record changed. Refresh and review its current state.']);
        }
    }

    public static function audit(User $actor, string $action, string $type, int $id, string $before, string $after, string $reason, array $details = []): void
    {
        // Caller holds the business-row lock inside the same database transaction.
        $log = new AdminAuditLog;
        $log->forceFill(['admin_id' => $actor->id, 'action' => $action, 'target_type' => $type, 'target_id' => $id,
            'metadata' => ['previous_state' => $before, 'new_state' => $after, 'reason' => $reason] + $details])->save();
    }
}
