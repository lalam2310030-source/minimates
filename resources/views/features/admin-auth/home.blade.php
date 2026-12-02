<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="MiniMates administrator entry page."><title>Admin Home | MiniMates</title>
    @include('components.assets', ['feature' => 'admin-auth'])
</head>
<body class="admin-auth-home">
    <a class="skip-link" href="#admin-main">Skip to content</a>
    <header class="admin-auth-header"><a class="admin-auth-brand" href="{{ route('home') }}">MiniMates</a><span>Administration Portal</span><form method="post" action="{{ route('logout') }}">@csrf<button class="button button-outline" type="submit">Log out</button></form></header>
    <main id="admin-main" class="admin-auth-entry">
        <span class="admin-auth-eyebrow">ADMIN HOME</span><h1>Welcome, {{ auth()->user()->name }}</h1><p>You are signed in as an administrator.</p>
        <section class="admin-auth-intro" aria-labelledby="admin-active"><span class="admin-auth-status">Authentication active</span><h2 id="admin-active">Your secure entry point</h2><p>Admin authentication is active. Platform management tools will be available in the next development phase.</p><p>Full platform management arrives in F8.</p></section>
        <a class="admin-auth-back" href="{{ route('home') }}">Back to MiniMates</a>
    </main>
</body>
</html>
