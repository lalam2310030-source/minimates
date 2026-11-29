<?php

/*
 * Feature: Feature assets.
 * How it works: Declares feature scripts and CSS dependencies so each page loads its own presentation code.
 */
// Shared assets load first, followed by the assets owned by the active feature.
return [
    'features' => [
        'provider' => ['script' => false],
        'provider-bidding' => ['script' => true, 'style_dependencies' => ['provider']],
        'home' => ['script' => true],
        'login' => ['script' => true],
        'registration' => ['script' => true],
        'catalog' => ['script' => true],
        'dashboard' => ['script' => true, 'style_dependencies' => ['catalog']],
        'booking' => ['script' => true],
        'profile' => ['script' => false],
        'bidding-posts' => ['script' => false],
    ],
];
