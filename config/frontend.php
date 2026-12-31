<?php

/*
 * Feature: Feature assets.
 * Declares assets for currently integrated features.
 */

return [
    'features' => [
        'provider-commission' => ['script' => false, 'style_dependencies' => ['provider', 'admin-management', 'payments']],
        'payments' => ['script' => true, 'style_dependencies' => ['provider', 'admin-management']],
        'disputes' => ['script' => false, 'style_dependencies' => ['provider', 'admin-management']],
        'admin-management' => ['script' => false, 'style_dependencies' => ['provider']],
        'admin-dashboard' => ['script' => true, 'style_dependencies' => ['admin-management', 'payments']],
        'admin-auth' => ['script' => true],
        'task-progress' => ['script' => true, 'style_dependencies' => ['provider', 'task-assignment']],
        'home' => ['script' => true],
        'catalog' => ['script' => true],
        'dashboard' => ['script' => true, 'style_dependencies' => ['catalog']],
        'dashboard-theme' => ['script' => false],
        'booking' => ['script' => true],
        'profile' => ['script' => false],
        'bidding-posts' => ['script' => false],
        'provider' => ['script' => false],
        'provider-matching' => ['script' => false, 'style_dependencies' => ['catalog']],
        'provider-invitations' => ['script' => false, 'style_dependencies' => ['provider']],
        'provider-availability' => ['script' => false, 'style_dependencies' => ['provider']],
        'task-assignment' => ['script' => true, 'style_dependencies' => ['provider', 'provider-bidding']],
        'provider-bidding' => ['script' => true, 'style_dependencies' => ['provider']],
        'bid-acceptance' => ['script' => true, 'style_dependencies' => ['provider', 'provider-bidding']],
        'registration' => ['script' => true],
        'login' => ['script' => true],
        'notifications' => ['script' => false],
        'messaging' => ['script' => true, 'style_file' => 'messages', 'script_file' => 'messages'],
    ],
];
