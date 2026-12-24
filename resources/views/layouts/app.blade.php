<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Only pages with this tag open a live connection (resources/js/echo.js). Guest pages do not. --}}
    <meta name="dmeas-live" content="on">
    <title>@yield('title', 'Dashboard') | DMEAS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-body">
    {{--
    | Main layout for logged-in users (redesigned in Part 11):
    | - a deep ember-red side rail with the menu on screens 992 px and wider;
    | - on phones and tablets the same menu slides in from the left (Bootstrap's offcanvas-lg),
    |   opened by the menu button in the top bar. It is one list of links, written once;
    | - a top bar with the live indicator, the bell and the person's menu;
    | - the page itself.
    --}}
    <a href="#main" class="skip-link visually-hidden-focusable">Skip to the page</a>

    @php
        $me = auth()->user(); // "me", so it never hides a $user that a page was given (an admin editing someone)
        // Which link is marked as the current page. A page can say it with $navSection (the
        // incident page does: the same incident belongs to "My reports" for its reporter and
        // "Incidents" for a department officer). Otherwise the route name decides.
        $currentNav = $navSection ?? match (true) {
            request()->routeIs('dashboard') => 'dashboard',
            request()->routeIs('map.*', 'admin.places.*', 'admin.facilities.*', 'admin.evacuation-routes.*') => 'map',
            request()->routeIs('incidents.create') => 'report',
            request()->routeIs('incidents.index') => 'reports',
            request()->routeIs('department.incidents.*') => 'department',
            request()->routeIs('department.teams.*') => 'teams',
            request()->routeIs('verification.*') => 'verification',
            request()->routeIs('analytics.*') => 'analytics',
            request()->routeIs('history.*') => 'history',
            request()->routeIs('admin.users.*') => 'users',
            request()->routeIs('admin.departments.*') => 'departments',
            request()->routeIs('admin.routing.*') => 'routing',
            request()->routeIs('profile.*') => 'profile',
            default => null,
        };
        $bellCount = $me->unreadNotifications()->count();
        // Two letters for the round picture in the top bar: "Nimal Jayawardena" becomes "NJ".
        $initials = App\Support\Initials::of($me->name);
    @endphp

    <div class="app-shell">
        {{-- The menu. aria-current marks the page you are on, for screen readers as well as by eye. --}}
        <nav class="app-rail offcanvas-lg offcanvas-start" id="appNav" tabindex="-1" aria-label="Main menu">
            <div class="app-rail-inner">
                <div class="rail-top">
                    <a class="rail-brand" href="{{ route('dashboard') }}">
                        <span class="rail-logo"><i class="bi bi-shield-exclamation" aria-hidden="true"></i></span>
                        <span class="rail-brand-name">DMEAS</span>
                    </a>
                    <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas"
                            data-bs-target="#appNav" aria-label="Close the menu"></button>
                </div>

                <ul class="rail-nav">
                    <li>
                        <a class="rail-link {{ $currentNav === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}"
                           @if ($currentNav === 'dashboard') aria-current="page" @endif>
                            <i class="bi bi-grid-1x2" aria-hidden="true"></i><span class="rail-label">Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a class="rail-link {{ $currentNav === 'map' ? 'active' : '' }}" href="{{ route('map.index') }}"
                           @if ($currentNav === 'map') aria-current="page" @endif>
                            <i class="bi bi-map" aria-hidden="true"></i><span class="rail-label">Map</span>
                        </a>
                    </li>
                    @can('create', App\Models\Incident::class)
                        <li>
                            <a class="rail-link {{ $currentNav === 'report' ? 'active' : '' }}" href="{{ route('incidents.create') }}"
                               @if ($currentNav === 'report') aria-current="page" @endif>
                                <i class="bi bi-megaphone" aria-hidden="true"></i><span class="rail-label">Report</span>
                            </a>
                        </li>
                        <li>
                            <a class="rail-link {{ $currentNav === 'reports' ? 'active' : '' }}" href="{{ route('incidents.index') }}"
                               @if ($currentNav === 'reports') aria-current="page" @endif>
                                <i class="bi bi-journal-text" aria-hidden="true"></i><span class="rail-label">My reports</span>
                            </a>
                        </li>
                    @endcan
                    @if ($me->role === App\Enums\Role::DepartmentOfficer && $me->department_id)
                        @php($needTeamCount = App\Models\Incident::forDepartment($me->department_id)->where('status', App\Enums\IncidentStatus::UnderInvestigation)->count())
                        <li>
                            <a class="rail-link {{ $currentNav === 'department' ? 'active' : '' }}" href="{{ route('department.incidents.index') }}"
                               data-live-department="{{ $me->department_id }}"
                               @if ($currentNav === 'department') aria-current="page" @endif>
                                <i class="bi bi-list-task" aria-hidden="true"></i><span class="rail-label">Incidents</span>
                                @if ($needTeamCount > 0)
                                    <span class="badge rounded-pill text-bg-warning ms-1" data-waiting-count>{{ $needTeamCount }}<span class="visually-hidden"> need a team</span></span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a class="rail-link {{ $currentNav === 'teams' ? 'active' : '' }}" href="{{ route('department.teams.index') }}"
                               @if ($currentNav === 'teams') aria-current="page" @endif>
                                <i class="bi bi-people" aria-hidden="true"></i><span class="rail-label">Teams</span>
                            </a>
                        </li>
                    @endif
                    @if ($me->role === App\Enums\Role::GovernmentOfficer)
                        @php($waitingCount = App\Models\Incident::awaitingVerification()->count())
                        <li>
                            <a class="rail-link {{ $currentNav === 'verification' ? 'active' : '' }}" href="{{ route('verification.index') }}" data-live-verification
                               @if ($currentNav === 'verification') aria-current="page" @endif>
                                <i class="bi bi-clipboard-check" aria-hidden="true"></i><span class="rail-label">Verification</span>
                                @if ($waitingCount > 0)
                                    <span class="badge rounded-pill text-bg-warning ms-1" data-waiting-count>{{ $waitingCount }}<span class="visually-hidden"> waiting</span></span>
                                @endif
                            </a>
                        </li>
                    @endif
                    @if ($me->hasRole(App\Enums\Role::GovernmentOfficer, App\Enums\Role::Admin))
                        <li>
                            <a class="rail-link {{ $currentNav === 'analytics' ? 'active' : '' }}" href="{{ route('analytics.index') }}"
                               @if ($currentNav === 'analytics') aria-current="page" @endif>
                                <i class="bi bi-graph-up" aria-hidden="true"></i><span class="rail-label">Analytics</span>
                            </a>
                        </li>
                    @endif
                    {{-- Incident history and reports (C12): every officer, IncidentPolicy::viewAny. --}}
                    @can('viewAny', App\Models\Incident::class)
                        <li>
                            <a class="rail-link {{ $currentNav === 'history' ? 'active' : '' }}" href="{{ route('history.index') }}"
                               @if ($currentNav === 'history') aria-current="page" @endif>
                                <i class="bi bi-clock-history" aria-hidden="true"></i><span class="rail-label">History</span>
                            </a>
                        </li>
                    @endcan
                    @if ($me->isAdmin())
                        <li>
                            <a class="rail-link {{ $currentNav === 'users' ? 'active' : '' }}" href="{{ route('admin.users.index') }}"
                               @if ($currentNav === 'users') aria-current="page" @endif>
                                <i class="bi bi-person-badge" aria-hidden="true"></i><span class="rail-label">Users</span>
                            </a>
                        </li>
                        <li>
                            <a class="rail-link {{ $currentNav === 'departments' ? 'active' : '' }}" href="{{ route('admin.departments.index') }}"
                               @if ($currentNav === 'departments') aria-current="page" @endif>
                                <i class="bi bi-building" aria-hidden="true"></i><span class="rail-label">Departments</span>
                            </a>
                        </li>
                        <li>
                            <a class="rail-link {{ $currentNav === 'routing' ? 'active' : '' }}" href="{{ route('admin.routing.edit') }}"
                               @if ($currentNav === 'routing') aria-current="page" @endif>
                                <i class="bi bi-signpost-split" aria-hidden="true"></i><span class="rail-label">Routing</span>
                            </a>
                        </li>
                    @endif
                </ul>

                <div class="rail-foot">
                    <a class="rail-link {{ $currentNav === 'profile' ? 'active' : '' }}" href="{{ route('profile.edit') }}"
                       @if ($currentNav === 'profile') aria-current="page" @endif>
                        <i class="bi bi-person-gear" aria-hidden="true"></i><span class="rail-label">Profile</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rail-link">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="rail-label">Log out</span>
                        </button>
                    </form>
                </div>
            </div>
        </nav>

        <div class="app-main">
            <header class="app-topbar">
                <button class="topbar-button d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appNav"
                        aria-controls="appNav" aria-label="Open the menu">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
                <a class="topbar-brand d-lg-none" href="{{ route('dashboard') }}">
                    <i class="bi bi-shield-exclamation" aria-hidden="true"></i> DMEAS
                </a>
                <p class="topbar-date d-none d-lg-block">{{ now()->isoFormat('dddd, D MMMM YYYY') }}</p>

                <div class="topbar-actions">
                    {{-- Shows whether live updates are working. Hidden until resources/js/live.js starts. --}}
                    <span class="live-status" data-live-status data-state="connecting" role="status" hidden>
                        <span class="live-dot" aria-hidden="true"></span>
                        <span data-live-label>Connecting...</span>
                    </span>

                    {{-- Alerts and updates (C06). The count (not read yet) updates live (live.js, section 7). --}}
                    <a href="{{ route('alerts.index') }}" class="nav-bell" data-live-bell="{{ $me->id }}"
                       @if (request()->routeIs('alerts.*')) aria-current="page" @endif>
                        <i class="bi bi-bell{{ request()->routeIs('alerts.*') ? '-fill' : '' }}" aria-hidden="true"></i>
                        <span class="visually-hidden">Alerts</span>
                        @if ($bellCount > 0)
                            <span class="badge rounded-pill text-bg-warning" data-waiting-count>{{ $bellCount }}<span class="visually-hidden"> unread</span></span>
                        @endif
                    </a>

                    <div class="dropdown">
                        <button class="user-chip dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="user-avatar" aria-hidden="true">{{ $initials }}</span>
                            <span class="user-chip-text">
                                <span class="nav-user-name">{{ $me->name }}</span>
                                <span class="user-chip-role">{{ $me->role->label() }}</span>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><span class="dropdown-item-text small text-muted">{{ $me->name }}, {{ $me->role->label() }}</span></li>
                            <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person-gear"></i> My profile</a></li>
                            {{-- Announcements (FR-62): for everyone who responds, with how many are still new. --}}
                            @can('viewAny', App\Models\Announcement::class)
                                {{-- One-line @php, like the counts above: a block @php after those confuses Blade. --}}
                                @php($newAnnouncementCount = App\Models\Announcement::seenBy($me)->newFor($me)->count())
                                <li>
                                    <a class="dropdown-item d-flex justify-content-between align-items-center gap-3" href="{{ route('announcements.index') }}">
                                        <span><i class="bi bi-megaphone"></i> Announcements</span>
                                        @if ($newAnnouncementCount > 0)
                                            <span class="badge text-bg-dark">{{ $newAnnouncementCount }} new</span>
                                        @endif
                                    </a>
                                </li>
                            @endcan
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right"></i> Log out</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </header>

            <main id="main" class="app-content" tabindex="-1">
                {{-- A new alert or update arrives here live, on every page (FR-24). Filled by live.js, section 7. --}}
                <div class="live-alert" data-live-alert-bar role="alert" hidden></div>
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
