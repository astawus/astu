@php
    $sections = [
        ['route' => 'portal.parent.show', 'label' => 'Overview', 'icon' => 'bi-person-vcard'],
        ['route' => 'portal.parent.results', 'label' => 'Results', 'icon' => 'bi-clipboard-data'],
        ['route' => 'portal.parent.attendance', 'label' => 'Attendance', 'icon' => 'bi-calendar-check'],
        ['route' => 'portal.parent.timetable', 'label' => 'Timetable', 'icon' => 'bi-calendar-week'],
        ['route' => 'portal.parent.assignments', 'label' => 'Assignments', 'icon' => 'bi-journal-text'],
        ['route' => 'portal.parent.learning', 'label' => 'Learning', 'icon' => 'bi-graph-up-arrow'],
        ['route' => 'portal.parent.resources', 'label' => 'Resources', 'icon' => 'bi-collection'],
        ['route' => 'portal.parent.payments', 'label' => 'Payments', 'icon' => 'bi-cash-coin'],
        ['route' => 'portal.parent.announcements', 'label' => 'Announcements', 'icon' => 'bi-megaphone'],
        ['route' => 'portal.parent.teachers', 'label' => 'Teachers', 'icon' => 'bi-person-workspace'],
        ['route' => 'portal.parent.notifications', 'label' => 'SMS history', 'icon' => 'bi-chat-left-text'],
    ];
@endphp

<nav aria-label="Child portal sections" class="d-flex flex-wrap gap-2 mb-4">
    @foreach ($sections as $section)
        @php($active = request()->routeIs($section['route']) || ($section['route'] === 'portal.parent.results' && request()->routeIs('portal.parent.report-card')))
        <a href="{{ route($section['route'], $student) }}"
           class="btn btn-sm {{ $active ? 'btn-primary' : 'btn-outline-secondary' }}"
           @if ($active) aria-current="page" @endif>
            <i class="bi {{ $section['icon'] }} me-1" aria-hidden="true"></i>{{ $section['label'] }}
        </a>
    @endforeach
</nav>
