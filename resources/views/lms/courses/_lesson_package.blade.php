@php($lessonPackage = $lesson->package)
<div class="mt-2">
    @if ($lessonPackage)
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <span class="badge-soft blue">{{ $lessonPackage->typeLabel() }}</span>
            <span class="small text-muted">{{ $lessonPackage->original_name }}</span>
            <a href="{{ route('lms.packages.launch', $lessonPackage) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Preview package</a>
            <form method="POST" action="{{ route('lms.packages.destroy', $lessonPackage) }}" data-confirm="Remove this learning package?">
                @csrf @method('DELETE')
                <button class="btn btn-sm btn-link text-danger p-0">Remove package</button>
            </form>
        </div>
    @endif
    <form method="POST" action="{{ route('lms.packages.store', $lesson) }}" enctype="multipart/form-data" class="row g-1 align-items-end">
        @csrf
        <div class="col-sm-4">
            <label class="form-label small mb-1" for="packageType{{ $lesson->id }}">Package type</label>
            <select name="package_type" id="packageType{{ $lesson->id }}" class="form-select form-select-sm" aria-label="Package type for {{ $lesson->title }}">
                <option value="scorm">SCORM 1.2 (.zip)</option>
                <option value="h5p">H5P (.h5p)</option>
            </select>
        </div>
        <div class="col-sm-5">
            <label class="form-label small mb-1" for="packageFile{{ $lesson->id }}">Package file</label>
            <input type="file" name="package_file" id="packageFile{{ $lesson->id }}" class="form-control form-control-sm" accept=".zip,.h5p" required aria-label="Package file for {{ $lesson->title }}">
        </div>
        <div class="col-sm-3 d-grid">
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>{{ $lessonPackage ? 'Replace package' : 'Upload package' }}</button>
        </div>
    </form>
</div>
