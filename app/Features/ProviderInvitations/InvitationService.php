<?php

namespace App\Features\ProviderInvitations;

use App\Features\Provider\NearbyRequestQuery;
use App\Models\BiddingPost;
use App\Models\ProviderInvitation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvitationService
{
    public function __construct(private NearbyRequestQuery $nearby) {}

    public function eligible(User $provider, int $postId): bool
    {
        return $provider->isProvider() && $provider->isActive()
            && $this->nearby->forProvider($provider, [])->whereKey($postId)->exists();
    }

    public function invite(User $customer, int $postId, int $providerId): ProviderInvitation
    {
        try {
            return DB::transaction(function () use ($customer, $postId, $providerId) {
                $post = $customer->biddingPosts()->lockForUpdate()->findOrFail($postId);
                if (! $post->canReceiveBids()) {
                    throw ValidationException::withMessages(['post_id' => 'This request is no longer open for proposals.']);
                }
                $provider = User::lockForUpdate()->findOrFail($providerId);
                if (! $this->eligible($provider, $post->id)) {
                    throw ValidationException::withMessages(['provider_id' => 'This provider is not eligible for the request.']);
                }
                if (ProviderInvitation::where('post_id', $postId)->where('provider_id', $providerId)->exists()) {
                    throw ValidationException::withMessages(['provider_id' => 'This provider has already been invited to this request.']);
                }

                return ProviderInvitation::create(['post_id' => $postId, 'provider_id' => $providerId, 'status' => 'pending']);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['provider_id' => 'This provider has already been invited to this request.']);
        }
    }

    public function change(User $actor, int $invitationId, string $action): ProviderInvitation
    {
        return DB::transaction(function () use ($actor, $invitationId, $action) {
            $owned = $action === 'cancel'
                ? ProviderInvitation::whereHas('post', fn ($query) => $query->where('customer_id', $actor->id))->findOrFail($invitationId)
                : ProviderInvitation::where('provider_id', $actor->id)->findOrFail($invitationId);
            $post = BiddingPost::lockForUpdate()->findOrFail($owned->post_id);
            $invitation = ProviderInvitation::lockForUpdate()->findOrFail($owned->id);
            if ($invitation->status !== 'pending' || ! $post->canReceiveBids()) {
                throw ValidationException::withMessages(['invitation' => 'This invitation is no longer active.']);
            }
            if ($action !== 'cancel' && ! $this->eligible($actor, $post->id)) {
                throw ValidationException::withMessages(['invitation' => 'This request is no longer eligible for your profile.']);
            }
            $invitation->status = match ($action) {
                'accept' => 'accepted', 'decline' => 'declined', 'cancel' => 'cancelled',
            };
            $invitation->save();

            return $invitation;
        }, 3);
    }
}
