@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="status" aria-atomic="true">
        <i class="bi bi-check-circle me-1" aria-hidden="true"></i> {!! nl2br(e(session('success'))) !!}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if (session('warning'))
    <div class="alert alert-warning alert-dismissible fade show" role="status" aria-atomic="true">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> {!! nl2br(e(session('warning'))) !!}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert" aria-atomic="true">
        <i class="bi bi-x-circle me-1" aria-hidden="true"></i> {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert" aria-atomic="true">
        <div class="fw-semibold mb-1"><i class="bi bi-x-circle me-1" aria-hidden="true"></i> Please correct the following:</div>
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
