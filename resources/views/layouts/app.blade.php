<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php($platformSettings = \App\Models\SystemSetting::values(['platform_name', 'maintenance_notice']))
    <title>@yield('title', 'Dashboard') · {{ ($platformSettings['platform_name'] ?? '') ?: config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    @include('partials.pwa')
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="app-shell">
    @include('partials.sidebar')

    <div class="sidebar-overlay" data-sidebar-close aria-hidden="true"></div>

    <div class="main-area">
        <header class="topbar">
            <button class="btn btn-sm btn-light d-lg-none" type="button" data-sidebar-toggle aria-controls="app-sidebar" aria-expanded="false" aria-label="Toggle navigation">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>

            <div class="d-flex align-items-center gap-2 flex-grow-1">
                @if ($tenantSchool ?? null)
                    <span class="school-pill"><i class="bi bi-building me-1" aria-hidden="true"></i>{{ $tenantSchool->name }}</span>
                @elseif ($isPlatformAdmin ?? false)
                    <span class="school-pill"><i class="bi bi-globe2 me-1" aria-hidden="true"></i>All schools</span>
                @endif
            </div>

            <div class="d-flex align-items-center gap-2">
                @include('partials.theme-toggle')

                @php($unreadNotificationCount = auth()->check() ? auth()->user()->unreadNotifications()->count() : 0)
                <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-light position-relative" title="Notifications" aria-label="Notifications{{ $unreadNotificationCount > 0 ? ', '.$unreadNotificationCount.' unread' : '' }}">
                    <i class="bi bi-bell" aria-hidden="true"></i>
                    @if ($unreadNotificationCount > 0)
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger iems-fs-06" aria-hidden="true">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                    @endif
                </a>

                @if ($isPlatformAdmin ?? false)
                    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary d-none d-md-inline-flex">
                        <i class="bi bi-buildings me-1" aria-hidden="true"></i> Schools
                    </a>
                @endif

                <div class="dropdown">
                    <button class="btn btn-sm btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true" aria-label="Account menu for {{ auth()->user()->name }}">
                        <span class="avatar-circle" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="d-none d-sm-inline text-start iems-lh-11">
                            <span class="d-block fw-semibold iems-fs-082">{{ auth()->user()->name }}</span>
                            <small class="text-muted iems-fs-07">{{ str_replace('_', ' ', auth()->user()->primaryRoleSlug() ?? 'user') }}</small>
                        </span>
                        <i class="bi bi-chevron-down iems-fs-07" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('notifications.index') }}"><i class="bi bi-bell me-2" aria-hidden="true"></i>Notifications @if ($unreadNotificationCount > 0)<span class="badge text-bg-danger ms-1">{{ $unreadNotificationCount }}</span>@endif</a></li>
                        <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person me-2" aria-hidden="true"></i>My profile</a></li>
                        <li><a class="dropdown-item" href="{{ route('profile.password.edit') }}"><i class="bi bi-key me-2" aria-hidden="true"></i>Change password</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sign out</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="page-content" id="main-content" tabindex="-1">
            @include('partials.flash')

            @if (trim((string) ($platformSettings['maintenance_notice'] ?? '')) !== '')
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> {!! nl2br(e($platformSettings['maintenance_notice'])) !!}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @hasSection('header')
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h1 class="page-title">@yield('header')</h1>
                        @hasSection('subtitle')
                            <div class="page-subtitle">@yield('subtitle')</div>
                        @endif
                    </div>
                    <div class="d-flex gap-2 flex-wrap no-print">@yield('actions')</div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
