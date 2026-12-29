<?php

namespace Tests\Feature\ProviderMatching;

use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RankingStrategyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['account_type' => 'customer']));
    }

    public function test_service_area_order_and_id_ties_are_global_before_pagination(): void
    {
        $last = $this->provider('Zulu area');
        $first = $this->provider('Alpha area');
        $second = $this->provider('Alpha area');
        for ($i = 0; $i < 10; $i++) {
            $this->provider('Middle area');
        }

        $this->get($this->url(['category' => 'plumbing']))->assertOk()
            ->assertViewHas('hasLocation', false)
            ->assertViewHas('providers', fn ($rows) => $rows->total() === 13
                && $rows->count() === 12
                && $rows->take(2)->pluck('id')->all() === [$first->id, $second->id]
                && ! $rows->contains('id', $last->id)
                && str_contains($rows->nextPageUrl(), 'category=plumbing'));
        $this->get($this->url(['category' => 'plumbing', 'page' => 2]))->assertOk()
            ->assertViewHas('providers', fn ($rows) => $rows->count() === 1 && $rows->first()->id === $last->id);
        Http::assertNothingSent();
    }

    public function test_distance_ties_use_area_then_id_and_unknown_locations_remain_last(): void
    {
        $missingZulu = $this->provider('Local Zulu');
        $zulu = $this->provider('Local Zulu', 0, 0);
        $alpha = $this->provider('Local Alpha', 0, 0);
        $alphaAgain = $this->provider('Local Alpha', 0, 0);
        $missingAlpha = $this->provider('Local Alpha');
        $far = $this->provider('Local Alpha', 1, 0);

        $this->get($this->url(['area' => 'Local', 'latitude' => 0, 'longitude' => 0]))->assertOk()
            ->assertViewHas('hasLocation', true)
            ->assertViewHas('providers', fn ($rows) => $rows->pluck('id')->all() === [
                $alpha->id, $alphaAgain->id, $zulu->id, $far->id, $missingAlpha->id, $missingZulu->id,
            ] && $rows->first()->matching_distance === 0.0 && $rows->last()->matching_distance === null);
        Http::assertNothingSent();
    }

    public function test_clearing_coordinates_switches_to_area_order_without_persisting_distances(): void
    {
        $far = $this->provider('Local Alpha', 1, 0);
        $near = $this->provider('Local Zulu', 0, 0);
        $snapshot = ProviderProfile::orderBy('id')->get()->toArray();

        $this->get($this->url(['area' => 'Local', 'latitude' => 0, 'longitude' => 0]))->assertOk()
            ->assertViewHas('providers', fn ($rows) => $rows->pluck('id')->all() === [$near->id, $far->id]);
        $this->get($this->url(['area' => 'Local', 'latitude' => '', 'longitude' => '']))->assertOk()
            ->assertViewHas('hasLocation', false)
            ->assertViewHas('providers', fn ($rows) => $rows->pluck('id')->all() === [$far->id, $near->id]
                && $rows->every(fn ($profile) => ! array_key_exists('matching_distance', $profile->getAttributes())));
        $this->assertSame($snapshot, ProviderProfile::orderBy('id')->get()->toArray());
    }

    #[DataProvider('rankingModes')]
    public function test_both_rankings_keep_empty_and_out_of_range_pages_valid(array $coordinates): void
    {
        $filters = ['area' => 'Local', 'category' => 'plumbing', ...$coordinates];
        $this->get($this->url($filters))->assertOk()
            ->assertViewHas('providers', fn ($rows) => $rows->total() === 0 && $rows->isEmpty());
        $this->provider('Local area', 0, 0);
        $this->get($this->url([...$filters, 'page' => 2]))->assertOk()
            ->assertViewHas('providers', fn ($rows) => $rows->total() === 1 && $rows->isEmpty()
                && $rows->currentPage() === 2 && str_contains($rows->previousPageUrl(), 'category=plumbing'));
    }

    public static function rankingModes(): array
    {
        return ['service area' => [[]], 'distance' => [['latitude' => 0, 'longitude' => 0]]];
    }

    private function url(array $filters): string
    {
        return route('customer.providers.index', $filters);
    }

    private function provider(string $area, ?float $latitude = null, ?float $longitude = null): ProviderProfile
    {
        $provider = User::factory()->create(['account_type' => 'provider']);
        $profile = $provider->providerProfile()->create([
            'headline' => 'Local plumbing professional', 'bio' => 'Experienced household service professional.',
            'categories' => ['plumbing'], 'service_area' => $area, 'years_experience' => 5,
        ]);
        $profile->forceFill(['service_latitude' => $latitude, 'service_longitude' => $longitude])->save();

        return $profile;
    }
}
