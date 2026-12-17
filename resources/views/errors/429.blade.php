@extends('errors.layout')

@section('title', 'Too many requests')
@section('icon', 'bi-hourglass-split')
@section('code', '429')
@section('heading', 'Slow down for a moment')
@section('message', 'Too many requests were sent in a short period. Wait a minute and try again.')
