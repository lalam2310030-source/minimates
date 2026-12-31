<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="A little help. A lot more living. Explore home and car services, create a request and keep your everyday tasks together with MiniMates.">
    <meta name="theme-color" content="#ff1535">
    <title>MiniMates — Your home. Our help.</title>
    <link rel="preload" href="{{ asset('assets/fonts/manrope-latin-variable.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ mmAsset('assets/css/landing/tokens.css') }}">
    <link rel="stylesheet" href="{{ mmAsset('assets/css/features/home/home.css') }}">
    <script src="{{ mmAsset('assets/js/features/home/home.js') }}" defer></script>
</head>
<body class="landing-page">
<a class="skip-link" href="#main">Skip to content</a>
@include('components.landing.navigation')
<main id="main" class="landing-main">
    @include('components.landing.ribbon')
    @include('components.landing.hero')
    @include('components.landing.introduction')
    @include('components.landing.services')
    @include('components.landing.how-it-works')
    @include('components.landing.featured-services')
    @include('components.landing.call-to-action')
</main>
@include('components.landing.footer')
</body>
</html>
