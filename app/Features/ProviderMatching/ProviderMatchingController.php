<?php

namespace App\Features\ProviderMatching;

use App\Features\ProviderAvailability\ScheduleMatcher;
use App\Features\ProviderInvitations\InvitationService;
use App\Models\BiddingPost;
use App\Models\ProviderInvitation;
use App\Models\ProviderProfile;
use App\Models\ProviderUnavailableDate;
use App\Models\ProviderWorkInterval;
use Illuminate\Http\Response;

class ProviderMatchingController
{
    public function __invoke(ProviderMatchingRequest $request, InvitationService $invitations, ScheduleMatcher $matcher): Response
    {
        $filters = $request->validated();
        $query = ProviderProfile::query()
            ->select(['id', 'user_id', 'headline', 'bio', 'categories', 'service_area', 'years_experience', 'hourly_rate', 'service_latitude', 'service_longitude'])
            ->with('user:id,name,account_type,account_status')
            ->whereHas('user', fn ($users) => $users->where('account_type', 'provider')->where('account_status', 'active'));

        if (! empty($filters['category'])) {
            $query->whereJsonContains('categories', $filters['category']);
        }

        if (! empty($filters['area'])) {
            // Escape LIKE wildcards so the selected area is treated as literal text.
            $area = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($filters['area'])).'%';
            $query->whereRaw("service_area LIKE ? ESCAPE '!'", [$area]);
        }

        $hasLocation = isset($filters['latitude'], $filters['longitude']);
        $ranking = $hasLocation ? new DistanceRanking : new ServiceAreaRanking;
        $providers = $ranking->paginate($query, $request);
        $eligiblePosts = BiddingPost::available()->where('customer_id', $request->user()->id)
            ->orderByDesc('id')->get(['id', 'title', 'category']);
        $selectedPost = isset($filters['post'])
            ? $request->user()->biddingPosts()->findOrFail($filters['post']) : null;
        $existing = $selectedPost ? ProviderInvitation::where('post_id', $selectedPost->id)
            ->whereIn('provider_id', $providers->pluck('user_id'))->with('post.customer')->get()->keyBy('provider_id') : collect();
        $inviteEligible = $selectedPost && $selectedPost->canReceiveBids()
            ? $providers->mapWithKeys(fn ($provider) => [$provider->user_id => $invitations->eligible($provider->user, $selectedPost->id)]) : collect();
        $scheduleSummaries = collect();
        $scheduleProviders = $providers->filter(fn ($provider) => $inviteEligible->get($provider->user_id) === true);
        if ($selectedPost && $selectedPost->canReceiveBids() && $scheduleProviders->isNotEmpty()) {
            $providerIds = $scheduleProviders->pluck('user_id');
            $intervals = ProviderWorkInterval::whereIn('provider_id', $providerIds)->get()->groupBy('provider_id');
            $unavailable = ProviderUnavailableDate::whereIn('provider_id', $providerIds)->get()->groupBy('provider_id');
            $scheduleSummaries = $scheduleProviders->mapWithKeys(fn ($provider) => [$provider->user_id => $matcher->status(
                $selectedPost, $intervals->get($provider->user_id, collect()), $unavailable->get($provider->user_id, collect())
            )]);
        }

        return response()->view('features.provider-matching.index', [
            'providers' => $providers,
            'hasLocation' => $hasLocation,
            'filters' => $filters,
            'categories' => config('tasks.categories'),
            'eligiblePosts' => $eligiblePosts, 'selectedPost' => $selectedPost,
            'existingInvitations' => $existing, 'inviteEligible' => $inviteEligible,
            'scheduleSummaries' => $scheduleSummaries,
            'activePage' => 'services',
            'pageLabel' => 'Find nearby providers',
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
