<?php

/*
 * Feature: Home / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\Home;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_home_renders_the_feature_assets_and_real_service_links(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('assets/css/features/home/home.css', false)
            ->assertSee('assets/js/features/home/home.js', false)
            ->assertSee(route('services.show', ['service' => 'car-wash']), false)
            ->assertSee('data-service-tabs', false);
    }
}
