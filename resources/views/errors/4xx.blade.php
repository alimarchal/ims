{{-- Refusals the framework has no page for, such as 400 (a list address with an unknown filter) and 405 --}}
@extends('errors::minimal')

@section('title', __('This address is not valid'))
@section('code', $exception->getStatusCode())
@section('message', __('This address is not valid'))
