@extends('errors.layout')
@section('title', 'Too many tries')
@section('code', 'Slow down a little')
@section('heading', 'Too many tries in a short time')
@section('message', 'Please wait a minute and try again.')
@section('actions')
    <a class="btn main" href="{{ url()->previous() }}">Go back</a>
    <a class="btn" href="{{ request()->is('admin', 'admin/*') ? '/admin' : '/' }}">Home</a>
@endsection
