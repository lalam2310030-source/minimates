{{-- Feature: Login. Owns this form and its welcome panel. --}}
@extends('layouts.auth', ['feature' => 'login'])

@section('title', 'Log in')
@section('card-class', 'is-login')

@section('form')
            <section class="mm-form-panel mm-login-panel" aria-labelledby="login-heading">
                <div class="mm-form-intro">
<span class="mm-form-badge"><?= mmIcon('user') ?>
</span>
<span class="mm-eyebrow">YOUR EVERYDAY, MADE EASIER</span>
<h1 id="login-heading" tabindex="-1">Welcome Back</h1>
<p>Your next helping hand is just a login away.</p>
</div>
                @if(session('status'))
                    <p class="mm-message" role="status">{{ session('status') }}</p>
                @endif
                <?php if (session('registered')): ?>
                    <p class="mm-message" role="status">Account created successfully. You can now log in.</p>
                <?php endif; ?>
<form class="auth-form" method="POST" action="{{ route('login.store') }}">
@csrf
                    <label class="form-field" for="login-email">
                        <span>Email Address</span>
                        <span class="input-shell">
<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
<rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.7"/>
<path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
<input id="login-email" value="{{ old('email') }}" type="email" name="email" placeholder="you@example.com" autocomplete="username" maxlength="150" @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror required>
</span>
                    </label>
                    @error('email')<p id="login-email-error" class="field-error">{{ $message }}</p>@enderror
                    <label class="form-field" for="login-password">
                        <span>Password</span>
                        <span class="input-shell">
<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
<rect x="4" y="10" width="16" height="11" rx="2" stroke="currentColor" stroke-width="1.7"/>
<path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
</svg>
<input id="login-password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror required>
<button class="password-toggle" type="button" data-password-toggle="login-password" aria-controls="login-password" aria-pressed="false" aria-label="Show password">Show</button>
</span>
                    </label>
                    @error('password')<p id="login-password-error" class="field-error">{{ $message }}</p>@enderror

                    <label class="checkbox-label remember-label" for="login-remember">
                        <input id="login-remember" name="remember" type="checkbox" value="1" @checked(old('remember'))>
                        <span>Remember Me</span>
                    </label>

                    <button class="button button-primary auth-submit" type="submit">
<span class="mm-submit-icon"><?= mmIcon('logout') ?>
</span>Login</button>
                </form>
                <p class="mm-switch">Don't have an account? <a href="{{ route('register') }}" data-auth-view="register">Sign Up</a>
</p>
            </section>
@endsection

@section('welcome')
                <div class="mm-welcome-copy mm-back">
                    <span class="mm-welcome-emblem"><?= mmIcon('home') ?>
</span>
<span class="mm-welcome-line" aria-hidden="true">
</span>
                    <h2>Your everyday.<br>A little easier.</h2>
                    <p>Pick up where you left off. Your service requests and everyday plans, together.</p>
                    <a class="mm-outline-button" href="{{ route('register') }}" data-auth-view="register">Sign Up</a>
                </div>
@endsection
