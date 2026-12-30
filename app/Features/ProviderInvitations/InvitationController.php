<?php

namespace App\Features\ProviderInvitations;

use App\Models\ProviderInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvitationController
{
    public function invite(Request $request, InvitationService $service): RedirectResponse
    {
        $data = $request->validate(['post_id' => ['required', 'integer', 'min:1'], 'provider_id' => ['required', 'integer', 'min:1']]);
        $service->invite($request->user(), (int) $data['post_id'], (int) $data['provider_id']);

        return redirect()->route('customer.providers.index', ['post' => $data['post_id']])->with('status', 'Invitation sent. The provider may review the request and choose whether to bid.');
    }

    public function cancel(Request $request, int $invitation, InvitationService $service): RedirectResponse
    {
        $record = $service->change($request->user(), $invitation, 'cancel');

        return redirect()->route('customer.providers.index', ['post' => $record->post_id])->with('status', 'Invitation cancelled. Its history has been kept.');
    }

    public function index(Request $request)
    {
        $invitations = ProviderInvitation::where('provider_id', $request->user()->id)
            ->with(['post' => fn ($query) => $query->select(['id', 'customer_id', 'category', 'public_service_area', 'budget_min', 'budget_max', 'preferred_date', 'bidding_deadline', 'status', 'moderation_status']), 'post.customer:id,account_type,account_status'])
            ->latest('id')->paginate(12);
        $rows = $invitations->through(fn ($invitation) => [
            'id' => $invitation->id, 'post_id' => $invitation->post_id,
            'status' => $invitation->displayStatus(),
            'category' => $invitation->post->category,
            'area' => $invitation->post->public_service_area ?: 'Configured service area match',
            'budget_min' => $invitation->post->budget_min, 'budget_max' => $invitation->post->budget_max,
            'preferred_date' => $invitation->post->preferred_date->format('d M Y'),
        ]);

        return response()->view('features.provider-invitations.index', ['invitations' => $rows,
            'categories' => config('tasks.categories'), 'activePage' => 'invitations', 'pageLabel' => 'Invitations',
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, int $invitation, InvitationService $service): RedirectResponse
    {
        $record = $service->change($request->user(), $invitation, 'accept');

        return redirect()->route('provider.bids.create', $record->post_id)->with('status', 'Invitation accepted. Review the request and submit a proposal if you wish.');
    }

    public function decline(Request $request, int $invitation, InvitationService $service): RedirectResponse
    {
        $service->change($request->user(), $invitation, 'decline');

        return redirect()->route('provider.invitations.index')->with('status', 'Invitation declined.');
    }
}
