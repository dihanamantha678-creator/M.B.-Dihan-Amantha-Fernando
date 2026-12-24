@extends('layouts.app')

@section('title', 'Admin dashboard')

@section('content')
    @php
        $accounts = $usersByRole->sum();
        $tools = [
            ['route' => 'admin.users.index', 'icon' => 'person-badge', 'name' => 'Users', 'text' => 'Add staff, change roles, turn accounts off', 'tint' => 'apricot'],
            ['route' => 'admin.departments.index', 'icon' => 'building', 'name' => 'Departments and teams', 'text' => 'Departments and their response teams', 'tint' => 'rose'],
            ['route' => 'admin.disaster-types.edit', 'icon' => 'broadcast', 'name' => 'Alert settings', 'text' => 'Who is alerted, how far, and the advice', 'tint' => 'peach'],
            ['route' => 'admin.sms.index', 'icon' => 'chat-text', 'name' => 'SMS log', 'text' => 'Every text message the system sent', 'tint' => 'sand'],
            ['route' => 'admin.places.index', 'icon' => 'geo-alt', 'name' => 'Shelters, hospitals and routes', 'text' => 'The places shown on the map', 'tint' => 'butter'],
            ['route' => 'admin.routing.edit', 'icon' => 'signpost-split', 'name' => 'Routing', 'text' => 'Which departments get each disaster', 'tint' => 'blush'],
        ];
    @endphp

    <x-hero :title="App\Support\Greeting::text().', '.auth()->user()->name"
            :lead="'Administrator dashboard. '.$accounts.' user accounts, '.$departmentsCount.' departments and '.$teamsCount.' response teams.'">
        <a href="{{ route('admin.users.index') }}" class="btn btn-accent">
            <i class="bi bi-person-badge" aria-hidden="true"></i> Manage users
        </a>
        <a href="{{ route('analytics.index') }}" class="btn btn-ghost-light">
            <i class="bi bi-graph-up" aria-hidden="true"></i> Analytics
        </a>
        <x-slot:aside>
            @include('dashboard.partials.ring', ['ring' => $teamsFree, 'word' => 'teams free',
                'caption' => $teamsFree['done'].' of '.$teamsFree['total'].' teams can be sent now', 'empty' => 'No response teams yet'])
        </x-slot:aside>
    </x-hero>

    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
        @include('partials.stat', ['label' => 'User accounts', 'value' => $accounts, 'icon' => 'people', 'colour' => 'primary', 'note' => 'All roles'])
        @include('partials.stat', ['label' => 'Departments', 'value' => $departmentsCount, 'icon' => 'building', 'colour' => 'secondary', 'note' => 'Get incidents by routing'])
        @include('partials.stat', ['label' => 'Response teams', 'value' => $teamsCount, 'icon' => 'truck', 'colour' => 'success', 'note' => 'Across all departments'])
        @include('partials.stat', ['label' => 'Open incidents', 'value' => $activeCount, 'icon' => 'exclamation-octagon', 'colour' => 'danger', 'note' => 'Verified and not closed yet'])
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            @include('dashboard.partials.week-chart', ['title' => 'Reports this week', 'what' => 'reports'])
        </div>
        <div class="col-lg-4">
            <section class="panel h-100" aria-labelledby="roles-title">
                <div class="panel-head">
                    <h2 id="roles-title" class="panel-title">Users by role</h2>
                </div>
                @include('dashboard.partials.meter-list', ['rows' => collect(\App\Enums\Role::cases())
                    ->map(fn ($role) => ['label' => $role->label(), 'count' => (int) ($usersByRole[$role->value] ?? 0)])])
            </section>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <section class="panel h-100" aria-labelledby="tools-title">
                <div class="panel-head">
                    <h2 id="tools-title" class="panel-title">Admin tools</h2>
                </div>
                <ul class="tool-grid">
                    @foreach ($tools as $tool)
                        <li>
                            <a href="{{ route($tool['route']) }}" class="tool-tile is-{{ $tool['tint'] }}">
                                <span class="tool-icon"><i class="bi bi-{{ $tool['icon'] }}" aria-hidden="true"></i></span>
                                <span class="tool-name">{{ $tool['name'] }}</span>
                                <span class="tool-desc">{{ $tool['text'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="panel h-100" aria-labelledby="activity-title">
                <div class="panel-head">
                    <h2 id="activity-title" class="panel-title">Recent activity</h2>
                </div>
                @if ($recentLogs->isEmpty())
                    <p class="text-muted mb-0">No activity recorded yet.</p>
                @else
                    <ul class="feed">
                        @foreach ($recentLogs as $log)
                            <li class="feed-item">
                                <span class="feed-icon" aria-hidden="true">{{ $log->user ? App\Support\Initials::of($log->user->name) : 'S' }}</span>
                                <div class="feed-text">
                                    <p class="feed-title">{{ $log->user?->name ?? 'System' }}</p>
                                    <p class="feed-body">{{ $log->description ?? $log->action }}</p>
                                    <p class="feed-meta">{{ $log->created_at->diffForHumans() }}@if ($log->ip_address), from {{ $log->ip_address }}@endif</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    {{-- Live: a new announcement arrives as this person's notification, and the panel refreshes itself. --}}
    <div data-live-refresh="App.Models.User.{{ auth()->id() }}" data-live-events="notification">
        @include('dashboard.partials.announcements')
    </div>
@endsection
