@extends('errors::minimal')

@section('title', __('Something went wrong'))
@section('code', $exception->getStatusCode())
@section('message', $exception->getMessage() ?: __('Something went wrong'))
