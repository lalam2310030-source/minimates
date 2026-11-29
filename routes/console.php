<?php

/*
 * Feature: Console routing.
 * How it works: Registers the project's closure-based Artisan commands.
 */
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
