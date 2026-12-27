@extends('errors.layout')
@section('title', 'Page expired')
@section('code', 'Page expired')
@section('heading', 'This page sat open too long')
@section('message', 'Nothing was lost on our side. Go back, refresh the page and try once more.')
@section('actions')
    <a class="btn main" href="{{ url()->previous() }}">Go back</a>
    <a class="btn" href="{{ request()->is('admin', 'admin/*') ? '/admin' : '/' }}">Home</a>
@endsection
