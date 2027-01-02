<nav class="sidebar-nav" aria-label="Main navigation">
    <div class="nav-section">Overview</div>
    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif href="{{ route('dashboard') }}">
        <i class="bi bi-grid-1x2" aria-hidden="true"></i> Dashboard
    </a>

    @if ($isPlatformAdmin ?? false)
        <div class="nav-section">Platform</div>
        <a class="nav-link {{ request()->routeIs('platform.schools.*') ? 'active' : '' }}" @if (request()->routeIs('platform.schools.*')) aria-current="page" @endif href="{{ route('platform.schools.index') }}">
            <i class="bi bi-buildings" aria-hidden="true"></i> Schools
        </a>
        @if (! ($tenantSchool ?? null))
            <a class="nav-link {{ request()->routeIs('platform.reports.index') ? 'active' : '' }}" @if (request()->routeIs('platform.reports.index')) aria-current="page" @endif href="{{ route('platform.reports.index') }}">
                <i class="bi bi-graph-up" aria-hidden="true"></i> Platform reports
            </a>
            <a class="nav-link {{ request()->routeIs('platform.reports.comparison') ? 'active' : '' }}" @if (request()->routeIs('platform.reports.comparison')) aria-current="page" @endif href="{{ route('platform.reports.comparison') }}">
                <i class="bi bi-bar-chart-line" aria-hidden="true"></i> School comparison
            </a>
            <a class="nav-link {{ request()->routeIs('platform.reports.predictions') ? 'active' : '' }}" @if (request()->routeIs('platform.reports.predictions')) aria-current="page" @endif href="{{ route('platform.reports.predictions') }}">
                <i class="bi bi-cpu" aria-hidden="true"></i> School predictions
            </a>
            <a class="nav-link {{ request()->routeIs('platform.reports.monitoring') ? 'active' : '' }}" @if (request()->routeIs('platform.reports.monitoring')) aria-current="page" @endif href="{{ route('platform.reports.monitoring') }}">
                <i class="bi bi-clipboard2-pulse" aria-hidden="true"></i> M&amp;E dashboard
            </a>
        @endif
        @can('backups.manage')
            <a class="nav-link {{ request()->routeIs('platform.backups.*') ? 'active' : '' }}" @if (request()->routeIs('platform.backups.*')) aria-current="page" @endif href="{{ route('platform.backups.index') }}">
                <i class="bi bi-hdd" aria-hidden="true"></i> Backups
            </a>
        @endcan
        @can('platform.queue.manage')
            <a class="nav-link {{ request()->routeIs('platform.queue.*') ? 'active' : '' }}" @if (request()->routeIs('platform.queue.*')) aria-current="page" @endif href="{{ route('platform.queue.index') }}">
                <i class="bi bi-cpu" aria-hidden="true"></i> Queue health
            </a>
        @endcan
        @can('platform.settings.manage')
            <a class="nav-link {{ request()->routeIs('platform.settings.*') ? 'active' : '' }}" @if (request()->routeIs('platform.settings.*')) aria-current="page" @endif href="{{ route('platform.settings.index') }}">
                <i class="bi bi-sliders" aria-hidden="true"></i> Platform settings
            </a>
        @endcan
    @endif

    @if ($tenantSchool ?? null)
        @can('academic.view')
            <div class="nav-section">Academics</div>
            @can('students.view')
                <a class="nav-link {{ request()->routeIs('students.*') ? 'active' : '' }}" @if (request()->routeIs('students.*')) aria-current="page" @endif href="{{ route('students.index') }}">
                    <i class="bi bi-people" aria-hidden="true"></i> Students
                </a>
            @endcan
            @can('guardians.view')
                <a class="nav-link {{ request()->routeIs('guardians.*') ? 'active' : '' }}" @if (request()->routeIs('guardians.*')) aria-current="page" @endif href="{{ route('guardians.index') }}">
                    <i class="bi bi-telephone" aria-hidden="true"></i> Guardians
                </a>
            @endcan
            @can('teachers.view')
                <a class="nav-link {{ request()->routeIs('teachers.*') ? 'active' : '' }}" @if (request()->routeIs('teachers.*')) aria-current="page" @endif href="{{ route('teachers.index') }}">
                    <i class="bi bi-person-video3" aria-hidden="true"></i> Teachers
                </a>
            @endcan
            @can('staff.view')
                <a class="nav-link {{ request()->routeIs('staff.*') ? 'active' : '' }}" @if (request()->routeIs('staff.*')) aria-current="page" @endif href="{{ route('staff.index') }}">
                    <i class="bi bi-person-badge" aria-hidden="true"></i> Staff
                </a>
            @endcan
            <a class="nav-link {{ request()->routeIs('academic.*') ? 'active' : '' }}" @if (request()->routeIs('academic.*')) aria-current="page" @endif href="{{ route('academic.index') }}">
                <i class="bi bi-diagram-3" aria-hidden="true"></i> Academic setup
            </a>
            <a class="nav-link {{ request()->routeIs('timetable.index') ? 'active' : '' }}" @if (request()->routeIs('timetable.index')) aria-current="page" @endif href="{{ route('timetable.index') }}">
                <i class="bi bi-calendar3" aria-hidden="true"></i> Timetable
            </a>
            <a class="nav-link {{ request()->routeIs('timetable.substitutions.*') ? 'active' : '' }}" @if (request()->routeIs('timetable.substitutions.*')) aria-current="page" @endif href="{{ route('timetable.substitutions.index') }}">
                <i class="bi bi-arrow-left-right" aria-hidden="true"></i> Substitutions
            </a>
        @endcan

        @can('attendance.mark')
            <div class="nav-section">Attendance</div>
            <a class="nav-link {{ request()->routeIs('attendance.mark') ? 'active' : '' }}" @if (request()->routeIs('attendance.mark')) aria-current="page" @endif href="{{ route('attendance.mark') }}">
                <i class="bi bi-check2-square" aria-hidden="true"></i> Mark attendance
            </a>
            <a class="nav-link {{ request()->routeIs('attendance.sessions*') ? 'active' : '' }}" @if (request()->routeIs('attendance.sessions*')) aria-current="page" @endif href="{{ route('attendance.sessions') }}">
                <i class="bi bi-journal-check" aria-hidden="true"></i> Registers
            </a>
        @else
            @can('attendance.view')
                <div class="nav-section">Attendance</div>
                <a class="nav-link {{ request()->routeIs('attendance.sessions*') ? 'active' : '' }}" @if (request()->routeIs('attendance.sessions*')) aria-current="page" @endif href="{{ route('attendance.sessions') }}">
                    <i class="bi bi-journal-check" aria-hidden="true"></i> Attendance registers
                </a>
            @endcan
        @endcan

        @can('attendance.reports')
            <a class="nav-link {{ request()->routeIs('attendance.reports') ? 'active' : '' }}" @if (request()->routeIs('attendance.reports')) aria-current="page" @endif href="{{ route('attendance.reports') }}">
                <i class="bi bi-bar-chart" aria-hidden="true"></i> Attendance reports
            </a>
        @endcan
        @can('sms.view')
            <a class="nav-link {{ request()->routeIs('sms.index') || request()->routeIs('sms.show') ? 'active' : '' }}" @if (request()->routeIs('sms.index') || request()->routeIs('sms.show')) aria-current="page" @endif href="{{ route('sms.index') }}">
                <i class="bi bi-chat-dots" aria-hidden="true"></i> SMS notifications
            </a>
            <a class="nav-link {{ request()->routeIs('sms.campaigns.*') ? 'active' : '' }}" @if (request()->routeIs('sms.campaigns.*')) aria-current="page" @endif href="{{ route('sms.campaigns.index') }}">
                <i class="bi bi-megaphone" aria-hidden="true"></i> SMS campaigns
            </a>
        @endcan

        @can('exams.view')
            <div class="nav-section">Examinations</div>
            <a class="nav-link {{ request()->routeIs('exams.*') ? 'active' : '' }}" @if (request()->routeIs('exams.*')) aria-current="page" @endif href="{{ route('exams.index') }}">
                <i class="bi bi-journal-text" aria-hidden="true"></i> Examinations
            </a>
            @can('results.view')
                <a class="nav-link {{ request()->routeIs('results.*') ? 'active' : '' }}" @if (request()->routeIs('results.*')) aria-current="page" @endif href="{{ route('results.index') }}">
                    <i class="bi bi-file-earmark-text" aria-hidden="true"></i> Results
                </a>
            @endcan
            @can('promotion.view')
                <a class="nav-link {{ request()->routeIs('promotion.*') ? 'active' : '' }}" @if (request()->routeIs('promotion.*')) aria-current="page" @endif href="{{ route('promotion.index') }}">
                    <i class="bi bi-arrow-up-right-circle" aria-hidden="true"></i> Promotion
                </a>
            @endcan
            @can('analytics.view')
                <a class="nav-link {{ request()->routeIs('analytics.index') ? 'active' : '' }}" @if (request()->routeIs('analytics.index')) aria-current="page" @endif href="{{ route('analytics.index') }}">
                    <i class="bi bi-activity" aria-hidden="true"></i> Analytics
                </a>
                <a class="nav-link {{ request()->routeIs('analytics.comparison') ? 'active' : '' }}" @if (request()->routeIs('analytics.comparison')) aria-current="page" @endif href="{{ route('analytics.comparison') }}">
                    <i class="bi bi-bar-chart-line" aria-hidden="true"></i> School comparison
                </a>
                <a class="nav-link {{ request()->routeIs('analytics.students.*') ? 'active' : '' }}" @if (request()->routeIs('analytics.students.*')) aria-current="page" @endif href="{{ route('analytics.students.index') }}">
                    <i class="bi bi-person-lines-fill" aria-hidden="true"></i> Student monitoring
                </a>
                <a class="nav-link {{ request()->routeIs('analytics.monitoring') ? 'active' : '' }}" @if (request()->routeIs('analytics.monitoring')) aria-current="page" @endif href="{{ route('analytics.monitoring') }}">
                    <i class="bi bi-clipboard2-pulse" aria-hidden="true"></i> M&amp;E dashboard
                </a>
                <a class="nav-link {{ request()->routeIs('indicators.index') ? 'active' : '' }}" @if (request()->routeIs('indicators.index')) aria-current="page" @endif href="{{ route('indicators.index') }}">
                    <i class="bi bi-clipboard-data" aria-hidden="true"></i> Indicators
                </a>
                <a class="nav-link {{ request()->routeIs('indicators.definitions.*') ? 'active' : '' }}" @if (request()->routeIs('indicators.definitions.*')) aria-current="page" @endif href="{{ route('indicators.definitions.index') }}">
                    <i class="bi bi-sliders" aria-hidden="true"></i> Indicator definitions
                </a>
            @endcan
        @endcan

        @can('lms.view')
            <div class="nav-section">Learning</div>
            <a class="nav-link {{ request()->routeIs('lms.courses.*') ? 'active' : '' }}" @if (request()->routeIs('lms.courses.*')) aria-current="page" @endif href="{{ route('lms.courses.index') }}">
                <i class="bi bi-collection-play" aria-hidden="true"></i> Courses
            </a>
            @can('lms.library.manage')
                <a class="nav-link {{ request()->routeIs('lms.library.*') ? 'active' : '' }}" @if (request()->routeIs('lms.library.*')) aria-current="page" @endif href="{{ route('lms.library.index') }}">
                    <i class="bi bi-book" aria-hidden="true"></i> E-library
                </a>
            @endcan
            <a class="nav-link {{ request()->routeIs('library.catalogue.index', 'library.catalogue.manage', 'library.titles.*', 'library.copies.*', 'library.labels.*') ? 'active' : '' }}" @if (request()->routeIs('library.catalogue.index', 'library.catalogue.manage', 'library.titles.*', 'library.copies.*', 'library.labels.*')) aria-current="page" @endif href="{{ route('library.catalogue.index') }}">
                <i class="bi bi-journal-bookmark" aria-hidden="true"></i> Library catalogue
            </a>
            @can('library.loans.manage')
                <a class="nav-link {{ request()->routeIs('library.circulation.*', 'library.loans.*') ? 'active' : '' }}" @if (request()->routeIs('library.circulation.*', 'library.loans.*')) aria-current="page" @endif href="{{ route('library.circulation.index') }}">
                    <i class="bi bi-arrow-left-right" aria-hidden="true"></i> Circulation
                </a>
            @endcan
            @can('lms.manage')
                <a class="nav-link {{ request()->routeIs('lms.categories.*') ? 'active' : '' }}" @if (request()->routeIs('lms.categories.*')) aria-current="page" @endif href="{{ route('lms.categories.index') }}">
                    <i class="bi bi-tags" aria-hidden="true"></i> Categories
                </a>
            @endcan
        @endcan

        @can('finance.view')
            <div class="nav-section">Finance</div>
            <a class="nav-link {{ request()->routeIs('finance.invoices.*') ? 'active' : '' }}" @if (request()->routeIs('finance.invoices.*')) aria-current="page" @endif href="{{ route('finance.invoices.index') }}">
                <i class="bi bi-receipt" aria-hidden="true"></i> Invoices
            </a>
            <a class="nav-link {{ request()->routeIs('finance.payments.*') ? 'active' : '' }}" @if (request()->routeIs('finance.payments.*')) aria-current="page" @endif href="{{ route('finance.payments.index') }}">
                <i class="bi bi-credit-card" aria-hidden="true"></i> Payments
            </a>
            <a class="nav-link {{ request()->routeIs('finance.refunds.*') ? 'active' : '' }}" @if (request()->routeIs('finance.refunds.*')) aria-current="page" @endif href="{{ route('finance.refunds.index') }}">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Refunds
            </a>
            <a class="nav-link {{ request()->routeIs('finance.scholarships.*') ? 'active' : '' }}" @if (request()->routeIs('finance.scholarships.*')) aria-current="page" @endif href="{{ route('finance.scholarships.index') }}">
                <i class="bi bi-award" aria-hidden="true"></i> Scholarships
            </a>
            <a class="nav-link {{ request()->routeIs('finance.adjustments.*') ? 'active' : '' }}" @if (request()->routeIs('finance.adjustments.*')) aria-current="page" @endif href="{{ route('finance.adjustments.index') }}">
                <i class="bi bi-journal-text" aria-hidden="true"></i> Adjustments
            </a>
            @can('finance.manage')
                <a class="nav-link {{ request()->routeIs('finance.fees.*') ? 'active' : '' }}" @if (request()->routeIs('finance.fees.*')) aria-current="page" @endif href="{{ route('finance.fees.index') }}">
                    <i class="bi bi-cash-coin" aria-hidden="true"></i> Fee structures
                </a>
                <a class="nav-link {{ request()->routeIs('finance.exemptions.*') ? 'active' : '' }}" @if (request()->routeIs('finance.exemptions.*')) aria-current="page" @endif href="{{ route('finance.exemptions.index') }}">
                    <i class="bi bi-shield-slash" aria-hidden="true"></i> Fee exemptions
                </a>
            @endcan
            @can('finance.configure')
                <a class="nav-link {{ request()->routeIs('finance.settings.*') ? 'active' : '' }}" @if (request()->routeIs('finance.settings.*')) aria-current="page" @endif href="{{ route('finance.settings.index') }}">
                    <i class="bi bi-bank" aria-hidden="true"></i> Payment instructions
                </a>
            @endcan
        @endcan

        @if (! auth()->user()->hasRole('student') && ! auth()->user()->hasRole('parent'))
            @canany(['messages.use', 'messages.oversight'])
                <div class="nav-section">Communication</div>
                @can('messages.use')
                    <a class="nav-link {{ request()->routeIs('messages.index') || request()->routeIs('messages.create') || request()->routeIs('messages.show') ? 'active' : '' }}" @if (request()->routeIs('messages.index') || request()->routeIs('messages.create') || request()->routeIs('messages.show')) aria-current="page" @endif href="{{ route('messages.index') }}">
                        <i class="bi bi-envelope" aria-hidden="true"></i> Messages
                    </a>
                @endcan
                @can('messages.oversight')
                    <a class="nav-link {{ request()->routeIs('messages.oversight') ? 'active' : '' }}" @if (request()->routeIs('messages.oversight')) aria-current="page" @endif href="{{ route('messages.oversight') }}">
                        <i class="bi bi-shield-check" aria-hidden="true"></i> Message oversight
                    </a>
                @endcan
            @endcanany
        @endif

        @canany(['reports.view', 'users.view', 'settings.view'])
            <div class="nav-section">Administration</div>
            @can('reports.view')
                <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" @if (request()->routeIs('reports.*')) aria-current="page" @endif href="{{ route('reports.index') }}">
                    <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i> Reports
                </a>
            @endcan
            @can('announcements.manage')
                <a class="nav-link {{ request()->routeIs('announcements.*') ? 'active' : '' }}" @if (request()->routeIs('announcements.*')) aria-current="page" @endif href="{{ route('announcements.index') }}">
                    <i class="bi bi-megaphone" aria-hidden="true"></i> Announcements
                </a>
            @endcan
            @can('users.view')
                <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" @if (request()->routeIs('users.*')) aria-current="page" @endif href="{{ route('users.index') }}">
                    <i class="bi bi-person-gear" aria-hidden="true"></i> Users
                </a>
            @endcan
            @can('settings.view')
                <a class="nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}" @if (request()->routeIs('settings.*')) aria-current="page" @endif href="{{ route('settings.index') }}">
                    <i class="bi bi-sliders" aria-hidden="true"></i> Settings
                </a>
            @endcan
            @can('audit.view')
                <a class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" @if (request()->routeIs('audit.*')) aria-current="page" @endif href="{{ route('audit.index') }}">
                    <i class="bi bi-shield-check" aria-hidden="true"></i> Audit log
                </a>
            @endcan
        @endcanany
    @endif

    @if (auth()->user()->hasRole('student'))
        <div class="nav-section">My learning</div>
        <a class="nav-link {{ request()->routeIs('portal.student.courses*') ? 'active' : '' }}" @if (request()->routeIs('portal.student.courses*')) aria-current="page" @endif href="{{ route('portal.student.courses') }}">
            <i class="bi bi-mortarboard" aria-hidden="true"></i> My courses
        </a>
        <a class="nav-link {{ request()->routeIs('portal.student.results*') ? 'active' : '' }}" @if (request()->routeIs('portal.student.results*')) aria-current="page" @endif href="{{ route('portal.student.results') }}">
            <i class="bi bi-clipboard-data" aria-hidden="true"></i> My results
        </a>
        <a class="nav-link {{ request()->routeIs('portal.student.attendance*') ? 'active' : '' }}" @if (request()->routeIs('portal.student.attendance*')) aria-current="page" @endif href="{{ route('portal.student.attendance') }}">
            <i class="bi bi-calendar-check" aria-hidden="true"></i> My attendance
        </a>
        <a class="nav-link {{ request()->routeIs('messages.*') ? 'active' : '' }}" @if (request()->routeIs('messages.*')) aria-current="page" @endif href="{{ route('messages.index') }}">
            <i class="bi bi-envelope" aria-hidden="true"></i> Messages
        </a>
    @endif

    @if (auth()->user()->hasRole('parent'))
        <div class="nav-section">My children</div>
        <a class="nav-link {{ request()->routeIs('portal.parent.*') ? 'active' : '' }}" @if (request()->routeIs('portal.parent.*')) aria-current="page" @endif href="{{ route('portal.parent.index') }}">
            <i class="bi bi-people" aria-hidden="true"></i> Children overview
        </a>
        <a class="nav-link {{ request()->routeIs('messages.*') ? 'active' : '' }}" @if (request()->routeIs('messages.*')) aria-current="page" @endif href="{{ route('messages.index') }}">
            <i class="bi bi-envelope" aria-hidden="true"></i> Messages
        </a>
    @endif
</nav>
