@extends('layouts.provider')
@section('title','Commission simulation result')
@section('content')
<div class="finance-workspace commission-page"><a href="{{ route('provider.commissions.show',$obligation->id) }}">&larr; Commission checkout / receipt</a><h1>Commission payment result</h1>@include('features.payments.notice')
<section class="provider-panel"><h2>{{ $obligation->assignment->post->title }}</h2><p>{{ $attempt->reference }}</p><p>{{ ucfirst($attempt->method) }} &middot; {{ \App\Features\Payments\Money::format($attempt->amount) }} &middot; {{ $attempt->status }}</p><p>{{ $attempt->result_note }}</p><p>Recorded result time: {{ $attempt->verified_at?->format('d M Y, H:i') ?? 'Awaiting server simulation result' }}</p>
@if($attempt->status==='pending')<p>Selection and initiation have not settled commission.</p>@foreach(['success'=>'Simulate Successful Commission Payment','failure'=>'Simulate Failed Commission Payment'] as $outcome=>$label)<form method="post" action="{{ route('provider.commissions.simulate-'.$outcome,[$obligation->id,$attempt->id]) }}" class="management-form">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Record this explicit simulation outcome; no actual funds move.</label><button class="admin-button" type="submit">{{ $label }}</button></form>@endforeach @endif</section></div>
@endsection
