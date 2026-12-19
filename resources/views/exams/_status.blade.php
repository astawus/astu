@php
    $statusColor = match (true) {
        $exam->locked_at !== null => 'gray',
        $exam->published_at !== null => 'green',
        $exam->status === 'approved' => 'blue',
        $exam->status === 'submitted' => 'amber',
        default => 'gray',
    };
@endphp
<span class="badge-soft {{ $statusColor }}">
    @if ($exam->locked_at !== null)
        <i class="bi bi-lock me-1" aria-hidden="true"></i>Locked
    @elseif ($exam->published_at !== null)
        <i class="bi bi-broadcast me-1" aria-hidden="true"></i>Published
    @else
        {{ ucfirst(str_replace('_', ' ', $exam->status)) }}
    @endif
</span>
