<?php

namespace App\Features\AdminManagement;

use App\Models\User;

class AdminAccountController
{
    public function update(ManagementRequest $request, User $user, AccountManagementService $service)
    {
        $service->change($request->user(), $user->id, $request->route('accountRole'), $request->route('accountAction') === 'suspend', $request->validated());

        return back()->with('status', 'Account access updated. Existing bookings, bids and assignments are preserved.');
    }
}
