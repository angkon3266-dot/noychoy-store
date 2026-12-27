@extends('errors.layout')
@section('title', 'Back in a moment')
@section('code', 'Back in a moment')
@section('heading', 'We’re updating the shop')
@section('message', 'This takes a minute or two. Your bag is safe; please refresh shortly.')
@section('actions')
    <a class="btn main" href="{{ request()->fullUrl() }}">Try again</a>
@endsection
