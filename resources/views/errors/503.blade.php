@extends('errors::minimal')

@php
    // Retry-After from `php artisan down --retry=N` (request time), or retryAfter when the page is
    // pre-rendered by `php artisan down --render="errors::503"`. Seconds; shown as whole minutes.
    $retry = isset($exception) && method_exists($exception, 'getHeaders')
        ? ($exception->getHeaders()['Retry-After'] ?? null)
        : ($retryAfter ?? null);
    $minutes = is_numeric($retry) && (int) $retry > 0 ? (int) ceil($retry / 60) : null;
@endphp

@section('title', 'Down for maintenance')
@section('code', '503')
@section('heading', 'Down for maintenance')
@section('message', "We're updating the portal. Please try again in a few minutes.")
@section('extra')
    @if ($minutes)
        <p class="error-text">We expect to be back in about {{ $minutes }} {{ $minutes === 1 ? 'minute' : 'minutes' }}.</p>
    @endif
@endsection
