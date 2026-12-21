@extends('errors::minimal')

@section('title', 'Something went wrong')
@section('code', '500')
@section('heading', 'Something went wrong')
@section('message', 'Something went wrong on our side. Please try again in a few minutes.')
@section('button')
    <a href="{{ url('/') }}" class="error-button">Go to the home page</a>
@endsection
