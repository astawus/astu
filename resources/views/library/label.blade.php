@extends('layouts.app')

@section('title', 'Label '.$copy->barcode)
@section('header', 'Library copy label')
@section('subtitle', $title->title.' - '.$copy->barcode)

@section('actions')
    <button class="btn btn-sm btn-primary" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print label</button>
    <a href="{{ route('library.labels.pdf', ['title_id' => $title->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Title label sheet (PDF)</a>
    <a href="{{ route('library.catalogue.manage') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to catalogue</a>
@endsection

@section('content')
<div class="mx-auto iems-maxw-760">
    <div class="card library-label">
        <div class="card-body p-4">
            <div class="text-center mb-3">
                <div class="small text-uppercase fw-bold text-muted">{{ $copy->school?->name ?? 'Library' }}</div>
                <h5 class="fw-bold mb-1">{{ $title->title }}</h5>
                <div class="small text-muted">
                    {{ $title->author ?: 'Unknown author' }}
                    @if ($title->isbn)
                        - ISBN {{ $title->isbn }}
                    @endif
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-center align-items-center gap-4">
                <div class="text-center">
                    <div class="border rounded p-2 bg-white d-inline-block">{!! $barcodeSvg !!}</div>
                    <div class="fw-semibold mt-2"><code>{{ $copy->barcode }}</code></div>
                </div>
                <div class="text-center">
                    <div class="border rounded p-2 bg-white d-inline-block">{!! $qrSvg !!}</div>
                    <div class="small text-muted mt-2">Copy #{{ $copy->id }}</div>
                </div>
            </div>

            <div class="small text-muted text-center mt-3">
                Shelf: {{ $copy->shelf_location ?: '-' }}
                - Status: {{ $copy->statusLabel() }}
                - Loan period: {{ $title->loan_days }} day(s)
            </div>
        </div>
    </div>
    <p class="text-center text-muted small mt-3">Scan the Code 128 barcode or QR payload at the circulation desk to issue or return this copy.</p>
</div>
@endsection
