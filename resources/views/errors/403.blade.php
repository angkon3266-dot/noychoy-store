@extends('errors.layout')
@section('title', 'Not allowed')
@section('code', 'Not allowed')
@section('heading', 'This page isn’t open to you')
@section('message', request()->is('admin', 'admin/*')
    ? 'Your sign-in doesn’t include this part of the admin. Ask the shop’s administrator if you need it.'
    : 'You may need to sign in first, or the link was meant for someone else.')
