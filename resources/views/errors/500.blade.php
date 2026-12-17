@extends('errors.layout')

@section('title', 'Server error')
@section('icon', 'bi-exclamation-octagon')
@section('code', '500')
@section('heading', 'The server could not complete the request')
@section('message', 'An unexpected error occurred. The details were logged for the administrator. No data was silently saved — check the record before retrying.')
