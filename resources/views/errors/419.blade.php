@extends('errors::layout')

@section('title', 'Page expired')
@section('code', '419')
@section('heading', 'Page expired')
@section('message', 'This page expired. Go back, refresh the page and try again.')
@section('button')
    <a href="{{ url('/login') }}" class="error-button">Sign in again</a>
@endsection
