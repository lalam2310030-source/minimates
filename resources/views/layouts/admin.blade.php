<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="MiniMates platform administration">
    <title>@yield('title', 'Overview') | MiniMates Admin</title>
    @include('components.assets', ['feature' => 'admin-dashboard', 'workspaceTheme' => true])
    @stack('styles')
</head>
<body class="admin-app dashboard-workspace">
<a class="skip-link" href="#admin-main">Skip to content</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-navigation">
        <a class="admin-brand" href="{{ route('admin.home') }}">{!! mmIcon('home') !!}<span>Mini<span>Mates</span><small>ADMINISTRATION</small></span></a>
        <p class="admin-nav-label">WORKSPACE</p>
        <nav aria-label="Administration">
            @foreach(['home' => ['Overview', 'grid'], 'customers.index' => ['Customers', 'user'], 'providers.index' => ['Providers', 'user'], 'bookings.index' => ['Bookings', 'calendar'], 'tasks.index' => ['Task posts', 'home'], 'bids.index' => ['Provider bids', 'check'], 'assignments.index' => ['Assignments', 'clock'], 'analytics.index' => ['Analytics', 'grid'], 'verification.index' => ['Provider verification', 'check'], 'reports.index' => ['Reports', 'user'], 'disputes.index' => ['Disputes', 'clock'], 'payments.index' => ['Payments', 'calendar'], 'refunds.index' => ['Refund requests', 'clock'], 'payouts.index' => ['Provider payouts', 'user'], 'financial-analytics.index' => ['Financial analytics', 'grid'], 'audit.index' => ['Audit log', 'clock']] as $key => [$label, $icon])
                @php($active = $key === 'home' ? request()->routeIs('admin.home', 'admin.dashboard') : request()->routeIs('admin.'.explode('.', $key)[0].'.*'))
                <a href="{{ route('admin.'.$key) }}" @if($active) aria-current="page" @endif>{!! mmIcon($icon) !!}{{ $label }}</a>
            @endforeach
            @foreach(['minipay'=>'MiniPay', 'minipay.offers'=>'Payment offers', 'commission'=>'Commission settings', 'cash-payments'=>'Cash Payment Monitoring', 'commission-settlements'=>'Commission settlements'] as $key=>$label)
            <a href="{{ route('admin.finance.'.$key) }}" @if(request()->routeIs('admin.finance.'.$key)) aria-current="page" @endif>{!! mmIcon('calendar') !!}{{ $label }}</a>
            @endforeach
            <a href="{{ route('admin.commissions.index') }}">{!! mmIcon('calendar') !!}Provider Commission Management</a>
            <a href="{{ route('admin.commission-wallet') }}">{!! mmIcon('grid') !!}Simulated Commission Wallet</a>
            <a href="{{ route('admin.unsettled-assignments') }}">{!! mmIcon('clock') !!}Unsettled Assignments</a>
        </nav>
        <div class="admin-sidebar-foot"><span class="admin-dot"></span> Platform monitoring<p>Thoughtful care. Clear oversight.</p><a href="{{ route('home') }}">Visit marketplace &rarr;</a></div>
    </aside>
    <div class="admin-workspace">
        <header class="admin-topbar"><button type="button" class="admin-menu" aria-controls="admin-navigation" aria-expanded="false" hidden>Menu</button><span>MiniMates <span class="admin-muted">/ Administration</span></span><div class="admin-identity"><span>{{ auth()->user()->name }}<small>Administrator</small></span><form action="{{ route('logout') }}" method="post">@csrf<button class="admin-button secondary" type="submit">Log out</button></form></div></header>
        <main id="admin-main" class="admin-main" tabindex="-1">
            <div class="admin-page-heading"><p class="admin-eyebrow">PLATFORM MANAGEMENT</p><h1>@yield('title', 'Overview')</h1><p>@yield('intro', 'A clear view of your local service community.')</p></div>
            @if($errors->any())<div class="admin-alert" role="alert"><strong>Please check the information below.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @if(session('status'))<div class="management-success" role="status">{{ session('status') }}</div>@endif
            @yield('content')
            <footer class="admin-footer">MiniMates administration <span>Times shown in {{ config('app.timezone') }} · Amounts in BDT</span></footer>
        </main>
    </div>
</div>
</body>
</html>
