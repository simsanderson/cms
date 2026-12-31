@extends('errors::minimal')

@section('title', __('Not allowed'))
@section('code', '403')
@section('message')
    {{ __('Your account cannot open this page.') }}
    <br><a href="{{ url('/admin') }}">{{ __('Back to the dashboard') }}</a>
@endsection
