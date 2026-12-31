@extends('layouts.admin')
@section('title', 'Provider bids')
@section('intro', 'Inspect provider offers and authoritative selection records.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Bid ID, task or provider'])
<section class="admin-panel">@include('features.admin-tasks.bid-table')</section>
@endsection
