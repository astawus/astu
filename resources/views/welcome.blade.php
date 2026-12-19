@extends('layouts.app')

@section('title', 'Integrated Education Management System')
@section('header', 'IEMS')
@section('subtitle', 'Integrated school management, learning and analytics platform.')

@section('content')
<div class="card">
    <div class="card-body text-center py-5">
        <div class="d-inline-flex align-items-center justify-content-center rounded-3 text-white mb-3 iems-mark-56"><i class="bi bi-mortarboard-fill fs-4" aria-hidden="true"></i></div>
        <h2 class="h4">Welcome to IEMS</h2>
        <p class="text-muted mb-4">Sign in with your school-issued account, or visit the public site to explore schools.</p>
        <div class="d-flex justify-content-center gap-2">
            <a href="{{ route('login') }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign in</a>
            <a href="{{ route('public.home') }}" class="btn btn-outline-secondary"><i class="bi bi-globe me-1" aria-hidden="true"></i>Public site</a>
        </div>
    </div>
</div>
@endsection
