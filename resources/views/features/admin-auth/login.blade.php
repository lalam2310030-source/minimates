@extends('layouts.auth', ['feature' => 'admin-auth'])
@section('title', 'Administration Portal')
@section('card-class', 'is-login admin-auth-card')
@section('form')
<section class="mm-form-panel admin-auth-panel" aria-labelledby="admin-login-heading">
    <div class="mm-form-intro"><span class="mm-eyebrow">MINIMATES ADMINISTRATION</span><h1 id="admin-login-heading" tabindex="-1">Administration Portal</h1><p>Sign in with your administrator account.</p></div>
    @if(session('status'))<p class="mm-message" role="status">{{ session('status') }}</p>@endif
    <form class="auth-form" method="post" action="{{ route('admin.login.submit') }}">
        @csrf
        <label class="form-field" for="admin-email"><span>Email address</span><span class="input-shell"><input id="admin-email" name="email" type="email" maxlength="150" autocomplete="username" value="{{ is_string(old('email')) ? old('email') : '' }}" required></span></label>
        <label class="form-field" for="admin-password"><span>Password</span><span class="input-shell"><input id="admin-password" name="password" type="password" autocomplete="current-password" required><button class="password-toggle" type="button" data-password-toggle="admin-password" aria-controls="admin-password" aria-pressed="false" aria-label="Show password" hidden>Show</button></span></label>
        <button class="button button-primary auth-submit" type="submit">Sign in to administration</button>
    </form>
    <p class="admin-auth-note">Administrator accounts are provisioned by an authorized system operator.</p>
</section>
@endsection
@section('welcome')
<div class="mm-welcome-copy"><span class="mm-eyebrow">A TRUSTED WORKSPACE</span><h2>Secure access.<br>Clear responsibilities.</h2><p>Your administrator workspace starts here. Access is restricted to provisioned administrators.</p><a class="mm-outline-button" href="{{ route('home') }}">Back to MiniMates</a></div>
@endsection
