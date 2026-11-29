<?php

/*
 * Feature: Application startup.
 * How it works: Lists the service providers Laravel loads while booting MiniMates.
 */
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
];
