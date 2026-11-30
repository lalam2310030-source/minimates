@extends('layouts.auth', ['feature' => 'login'])
@section('title', $pageTitle)
@section('card-class', 'is-login')
@section('form')
<section class="mm-form-panel" aria-labelledby="account-heading">
    <div class="mm-form-intro">
        <h1 id="account-heading">{{ $pageTitle }}</h1>
        <p>Welcome, {{ auth()->user()->name }}.</p>
    </div>
    @if(session('status'))<p class="mm-message" role="status">{{ session('status') }}</p>@endif
    <p>{{ auth()->user()->email }}</p>
    <p>Account: {{ ucfirst(auth()->user()->account_type) }}</p>
    <p>Your account is ready. More workspace features are coming soon.</p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="button button-primary auth-submit" type="submit">Log out</button>
    </form>
</section>
@endsection
@section('welcome')
<div class="mm-welcome-copy"><h2>Your everyday.<br>A little easier.</h2><p>Everyday services, closer to home.</p></div>
@endsection
