<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php($platformSettings = \App\Models\SystemSetting::values(['platform_name', 'maintenance_notice']))
    <title>@yield('title', 'Dashboard') · {{ ($platformSettings['platform_name'] ?? '') ?: config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    @stack('styles')
</head>
<body>
<div class="app-shell">
    @include('partials.sidebar')

    <div class="sidebar-overlay" onclick="document.body.classList.remove('sidebar-open')"></div>

    <div class="main-area">
        <header class="topbar">
            <button class="btn btn-sm btn-light d-lg-none" type="button" onclick="document.body.classList.toggle('sidebar-open')" aria-label="Toggle navigation">
                <i class="bi bi-list"></i>
            </button>

            <div class="d-flex align-items-center gap-2 flex-grow-1">
                @if ($tenantSchool ?? null)
                    <span class="school-pill"><i class="bi bi-building me-1"></i>{{ $tenantSchool->name }}</span>
                @elseif ($isPlatformAdmin ?? false)
                    <span class="school-pill"><i class="bi bi-globe2 me-1"></i>All schools</span>
                @endif
            </div>

            <div class="d-flex align-items-center gap-2">
                @php($unreadNotificationCount = auth()->check() ? auth()->user()->unreadNotifications()->count() : 0)
                <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-light position-relative" title="Notifications" aria-label="Notifications">
                    <i class="bi bi-bell"></i>
                    @if ($unreadNotificationCount > 0)
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger" style="font-size:.6rem">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                    @endif
                </a>

                @if ($isPlatformAdmin ?? false)
                    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary d-none d-md-inline-flex">
                        <i class="bi bi-buildings me-1"></i> Schools
                    </a>
                @endif

                <div class="dropdown">
                    <button class="btn btn-sm btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar-circle">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="d-none d-sm-inline text-start" style="line-height:1.1">
                            <span class="d-block fw-semibold" style="font-size:.82rem">{{ auth()->user()->name }}</span>
                            <small class="text-muted" style="font-size:.7rem">{{ str_replace('_', ' ', auth()->user()->primaryRoleSlug() ?? 'user') }}</small>
                        </span>
                        <i class="bi bi-chevron-down" style="font-size:.7rem"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('notifications.index') }}"><i class="bi bi-bell me-2"></i>Notifications @if ($unreadNotificationCount > 0)<span class="badge text-bg-danger ms-1">{{ $unreadNotificationCount }}</span>@endif</a></li>
                        <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person me-2"></i>My profile</a></li>
                        <li><a class="dropdown-item" href="{{ route('profile.password.edit') }}"><i class="bi bi-key me-2"></i>Change password</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="page-content">
            @include('partials.flash')

            @if (trim((string) ($platformSettings['maintenance_notice'] ?? '')) !== '')
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle me-1"></i> {!! nl2br(e($platformSettings['maintenance_notice'])) !!}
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

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
