<div class="sidebar-nav">
    <div class="nav-section">Overview</div>
    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
        <i class="bi bi-grid-1x2"></i> Dashboard
    </a>

    @if ($isPlatformAdmin ?? false)
        <div class="nav-section">Platform</div>
        <a class="nav-link {{ request()->routeIs('platform.schools.*') ? 'active' : '' }}" href="{{ route('platform.schools.index') }}">
            <i class="bi bi-buildings"></i> Schools
        </a>
        @if (! ($tenantSchool ?? null))
            <a class="nav-link {{ request()->routeIs('platform.reports.*') ? 'active' : '' }}" href="{{ route('platform.reports.index') }}">
                <i class="bi bi-graph-up"></i> Platform reports
            </a>
        @endif
        @can('backups.manage')
            <a class="nav-link {{ request()->routeIs('platform.backups.*') ? 'active' : '' }}" href="{{ route('platform.backups.index') }}">
                <i class="bi bi-hdd"></i> Backups
            </a>
        @endcan
        @can('platform.settings.manage')
            <a class="nav-link {{ request()->routeIs('platform.settings.*') ? 'active' : '' }}" href="{{ route('platform.settings.index') }}">
                <i class="bi bi-sliders"></i> Platform settings
            </a>
        @endcan
    @endif

    @if ($tenantSchool ?? null)
        @can('academic.view')
            <div class="nav-section">Academics</div>
            @can('students.view')
                <a class="nav-link {{ request()->routeIs('students.*') ? 'active' : '' }}" href="{{ route('students.index') }}">
                    <i class="bi bi-people"></i> Students
                </a>
            @endcan
            @can('teachers.view')
                <a class="nav-link {{ request()->routeIs('teachers.*') ? 'active' : '' }}" href="{{ route('teachers.index') }}">
                    <i class="bi bi-person-video3"></i> Teachers
                </a>
            @endcan
            @can('staff.view')
                <a class="nav-link {{ request()->routeIs('staff.*') ? 'active' : '' }}" href="{{ route('staff.index') }}">
                    <i class="bi bi-person-badge"></i> Staff
                </a>
            @endcan
            <a class="nav-link {{ request()->routeIs('academic.*') ? 'active' : '' }}" href="{{ route('academic.index') }}">
                <i class="bi bi-diagram-3"></i> Academic setup
            </a>
            <a class="nav-link {{ request()->routeIs('timetable.index') ? 'active' : '' }}" href="{{ route('timetable.index') }}">
                <i class="bi bi-calendar3"></i> Timetable
            </a>
            <a class="nav-link {{ request()->routeIs('timetable.substitutions.*') ? 'active' : '' }}" href="{{ route('timetable.substitutions.index') }}">
                <i class="bi bi-arrow-left-right"></i> Substitutions
            </a>
        @endcan

        @can('attendance.mark')
            <div class="nav-section">Attendance</div>
            <a class="nav-link {{ request()->routeIs('attendance.mark') ? 'active' : '' }}" href="{{ route('attendance.mark') }}">
                <i class="bi bi-check2-square"></i> Mark attendance
            </a>
            <a class="nav-link {{ request()->routeIs('attendance.sessions*') ? 'active' : '' }}" href="{{ route('attendance.sessions') }}">
                <i class="bi bi-journal-check"></i> Registers
            </a>
        @else
            @can('attendance.view')
                <div class="nav-section">Attendance</div>
                <a class="nav-link {{ request()->routeIs('attendance.sessions*') ? 'active' : '' }}" href="{{ route('attendance.sessions') }}">
                    <i class="bi bi-journal-check"></i> Attendance registers
                </a>
            @endcan
        @endcan

        @can('attendance.reports')
            <a class="nav-link {{ request()->routeIs('attendance.reports') ? 'active' : '' }}" href="{{ route('attendance.reports') }}">
                <i class="bi bi-bar-chart"></i> Attendance reports
            </a>
        @endcan
        @can('sms.view')
            <a class="nav-link {{ request()->routeIs('sms.index') || request()->routeIs('sms.show') ? 'active' : '' }}" href="{{ route('sms.index') }}">
                <i class="bi bi-chat-dots"></i> SMS notifications
            </a>
            <a class="nav-link {{ request()->routeIs('sms.campaigns.*') ? 'active' : '' }}" href="{{ route('sms.campaigns.index') }}">
                <i class="bi bi-megaphone"></i> SMS campaigns
            </a>
        @endcan

        @can('exams.view')
            <div class="nav-section">Examinations</div>
            <a class="nav-link {{ request()->routeIs('exams.*') ? 'active' : '' }}" href="{{ route('exams.index') }}">
                <i class="bi bi-journal-text"></i> Examinations
            </a>
            @can('results.view')
                <a class="nav-link {{ request()->routeIs('results.*') ? 'active' : '' }}" href="{{ route('results.index') }}">
                    <i class="bi bi-file-earmark-text"></i> Results
                </a>
            @endcan
            @can('promotion.view')
                <a class="nav-link {{ request()->routeIs('promotion.*') ? 'active' : '' }}" href="{{ route('promotion.index') }}">
                    <i class="bi bi-arrow-up-right-circle"></i> Promotion
                </a>
            @endcan
            @can('analytics.view')
                <a class="nav-link {{ request()->routeIs('analytics.*') ? 'active' : '' }}" href="{{ route('analytics.index') }}">
                    <i class="bi bi-activity"></i> Analytics
                </a>
                <a class="nav-link {{ request()->routeIs('indicators.*') ? 'active' : '' }}" href="{{ route('indicators.index') }}">
                    <i class="bi bi-clipboard-data"></i> Indicators
                </a>
            @endcan
        @endcan

        @can('lms.view')
            <div class="nav-section">Learning</div>
            <a class="nav-link {{ request()->routeIs('lms.courses.*') ? 'active' : '' }}" href="{{ route('lms.courses.index') }}">
                <i class="bi bi-collection-play"></i> Courses
            </a>
            @can('lms.library.manage')
                <a class="nav-link {{ request()->routeIs('lms.library.*') ? 'active' : '' }}" href="{{ route('lms.library.index') }}">
                    <i class="bi bi-book"></i> E-library
                </a>
            @endcan
            <a class="nav-link {{ request()->routeIs('library.catalogue.index', 'library.catalogue.manage', 'library.titles.*', 'library.copies.*') ? 'active' : '' }}" href="{{ route('library.catalogue.index') }}">
                <i class="bi bi-journal-bookmark"></i> Library catalogue
            </a>
            @can('library.loans.manage')
                <a class="nav-link {{ request()->routeIs('library.circulation.*', 'library.loans.*') ? 'active' : '' }}" href="{{ route('library.circulation.index') }}">
                    <i class="bi bi-arrow-left-right"></i> Circulation
                </a>
            @endcan
            @can('lms.manage')
                <a class="nav-link {{ request()->routeIs('lms.categories.*') ? 'active' : '' }}" href="{{ route('lms.categories.index') }}">
                    <i class="bi bi-tags"></i> Categories
                </a>
            @endcan
        @endcan

        @can('finance.view')
            <div class="nav-section">Finance</div>
            <a class="nav-link {{ request()->routeIs('finance.invoices.*') ? 'active' : '' }}" href="{{ route('finance.invoices.index') }}">
                <i class="bi bi-receipt"></i> Invoices
            </a>
            <a class="nav-link {{ request()->routeIs('finance.payments.*') ? 'active' : '' }}" href="{{ route('finance.payments.index') }}">
                <i class="bi bi-credit-card"></i> Payments
            </a>
            <a class="nav-link {{ request()->routeIs('finance.refunds.*') ? 'active' : '' }}" href="{{ route('finance.refunds.index') }}">
                <i class="bi bi-arrow-counterclockwise"></i> Refunds
            </a>
            <a class="nav-link {{ request()->routeIs('finance.scholarships.*') ? 'active' : '' }}" href="{{ route('finance.scholarships.index') }}">
                <i class="bi bi-award"></i> Scholarships
            </a>
            @can('finance.manage')
                <a class="nav-link {{ request()->routeIs('finance.fees.*') ? 'active' : '' }}" href="{{ route('finance.fees.index') }}">
                    <i class="bi bi-cash-coin"></i> Fee structures
                </a>
            @endcan
            @can('finance.configure')
                <a class="nav-link {{ request()->routeIs('finance.settings.*') ? 'active' : '' }}" href="{{ route('finance.settings.index') }}">
                    <i class="bi bi-bank"></i> Payment instructions
                </a>
            @endcan
        @endcan

        @if (! auth()->user()->hasRole('student') && ! auth()->user()->hasRole('parent'))
            @canany(['messages.use', 'messages.oversight'])
                <div class="nav-section">Communication</div>
                @can('messages.use')
                    <a class="nav-link {{ request()->routeIs('messages.index') || request()->routeIs('messages.create') || request()->routeIs('messages.show') ? 'active' : '' }}" href="{{ route('messages.index') }}">
                        <i class="bi bi-envelope"></i> Messages
                    </a>
                @endcan
                @can('messages.oversight')
                    <a class="nav-link {{ request()->routeIs('messages.oversight') ? 'active' : '' }}" href="{{ route('messages.oversight') }}">
                        <i class="bi bi-shield-check"></i> Message oversight
                    </a>
                @endcan
            @endcanany
        @endif

        @canany(['reports.view', 'users.view', 'settings.view'])
            <div class="nav-section">Administration</div>
            @can('reports.view')
                <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}">
                    <i class="bi bi-file-earmark-bar-graph"></i> Reports
                </a>
            @endcan
            @can('announcements.manage')
                <a class="nav-link {{ request()->routeIs('announcements.*') ? 'active' : '' }}" href="{{ route('announcements.index') }}">
                    <i class="bi bi-megaphone"></i> Announcements
                </a>
            @endcan
            @can('users.view')
                <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                    <i class="bi bi-person-gear"></i> Users
                </a>
            @endcan
            @can('settings.view')
                <a class="nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}" href="{{ route('settings.index') }}">
                    <i class="bi bi-sliders"></i> Settings
                </a>
            @endcan
            @can('audit.view')
                <a class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}">
                    <i class="bi bi-shield-check"></i> Audit log
                </a>
            @endcan
        @endcanany
    @endif

    @if (auth()->user()->hasRole('student'))
        <div class="nav-section">My learning</div>
        <a class="nav-link {{ request()->routeIs('portal.student.courses*') ? 'active' : '' }}" href="{{ route('portal.student.courses') }}">
            <i class="bi bi-mortarboard"></i> My courses
        </a>
        <a class="nav-link {{ request()->routeIs('portal.student.results*') ? 'active' : '' }}" href="{{ route('portal.student.results') }}">
            <i class="bi bi-clipboard-data"></i> My results
        </a>
        <a class="nav-link {{ request()->routeIs('portal.student.attendance*') ? 'active' : '' }}" href="{{ route('portal.student.attendance') }}">
            <i class="bi bi-calendar-check"></i> My attendance
        </a>
        <a class="nav-link {{ request()->routeIs('messages.*') ? 'active' : '' }}" href="{{ route('messages.index') }}">
            <i class="bi bi-envelope"></i> Messages
        </a>
    @endif

    @if (auth()->user()->hasRole('parent'))
        <div class="nav-section">My children</div>
        <a class="nav-link {{ request()->routeIs('portal.parent.*') ? 'active' : '' }}" href="{{ route('portal.parent.index') }}">
            <i class="bi bi-people"></i> Children overview
        </a>
        <a class="nav-link {{ request()->routeIs('messages.*') ? 'active' : '' }}" href="{{ route('messages.index') }}">
            <i class="bi bi-envelope"></i> Messages
        </a>
    @endif
</div>
