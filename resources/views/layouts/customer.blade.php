{{-- Feature: Shared customer layout. Reuse navigation and the workspace header for feature pages. --}}
@section('dashboard-theme', 'dashboard-workspace')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="@yield('description', 'Your MiniMates customer workspace.')">
    <title>@yield('title') | MiniMates</title>
    @include('components.assets', ['feature' => $feature, 'workspaceTheme' => true])
</head>
<body class="customer-page dashboard-workspace @yield('body-class')">
    <a class="skip-link" href="#main">Skip to content</a>
    <div class="customer-shell">
        @include('components.sidebar')
        <button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>
        <main class="customer-main" id="main">
            @include('components.header')
            @yield('content')
        </main>
    </div>
</body>
</html>
