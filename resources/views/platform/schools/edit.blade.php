@extends('layouts.app')

@section('title', 'Edit ' . $school->name)
@section('header', 'Edit school profile')
@section('subtitle', $school->name)
@section('actions')
    <a href="{{ route('platform.schools.show', $school) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Back</a>
@endsection

@section('content')
<form method="POST" action="{{ route('platform.schools.update', $school) }}" novalidate>
    @csrf
    @method('PUT')
    <div class="card">
        <div class="card-body">
            @include('platform.schools._form', ['school' => $school])
        </div>
        <div class="card-footer bg-white">
            <button class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i> Save changes</button>
        </div>
    </div>
</form>
@endsection
