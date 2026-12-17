@extends('errors.layout')

@section('title', 'Access denied')
@section('icon', 'bi-shield-lock')
@section('code', '403')
@section('heading', 'You cannot access this page')
@section('message', 'Your role does not include the permission required for this action, or you are acting outside the active school. If you believe you should have access, contact your school administrator.')
