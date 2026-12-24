@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-title mb-1">Users</h1>
            <p class="text-muted mb-0">Add staff accounts, change roles, and deactivate accounts.</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="btn btn-dark">
            <i class="bi bi-person-plus" aria-hidden="true"></i> Add staff account
        </a>
    </header>

    {{-- Filters use GET, so a filtered list has its own address and survives a page refresh. --}}
    <form method="GET" action="{{ route('admin.users.index') }}" class="panel mb-4" role="search">
        <div class="row g-3 align-items-end">
            <div class="col-md-5">
                <label for="search" class="form-label">Name or email</label>
                <input type="search" id="search" name="search" value="{{ $filters['search'] }}" class="form-control">
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="role" class="form-label">Role</label>
                <select id="role" name="role" class="form-select">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected($filters['role'] === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="deactivated" @selected($filters['status'] === 'deactivated')>Deactivated</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-outline-dark w-100">Filter</button>
            </div>
        </div>
        @if (array_filter($filters))
            <a href="{{ route('admin.users.index') }}" class="d-inline-block small mt-2">Clear filters</a>
        @endif
    </form>

    <section class="panel p-0" aria-label="User accounts">
        @if ($users->isEmpty())
            <p class="text-muted p-4 mb-0">No accounts match these filters.</p>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 user-table">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Role</th>
                            <th scope="col">Department or team</th>
                            <th scope="col">District</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $account)
                            <tr @class(['is-deactivated' => ! $account->is_active])>
                                <td>
                                    <div class="fw-semibold">
                                        {{ $account->name }}
                                        @if ($account->is(auth()->user()))
                                            <span class="badge text-bg-light border ms-1">You</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted">{{ $account->email }}</div>
                                </td>
                                <td>{{ $account->role->label() }}</td>
                                <td>{{ $account->responseTeam?->name ?? $account->department?->name ?? 'None' }}</td>
                                <td>{{ $account->district }}</td>
                                <td>
                                    @if ($account->is_active)
                                        <span class="badge text-bg-light border">Active</span>
                                    @else
                                        <span class="badge text-bg-secondary">Deactivated</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.users.edit', $account) }}" class="btn btn-sm btn-outline-dark">
                                        Edit<span class="visually-hidden"> {{ $account->name }}</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="mt-3">{{ $users->links() }}</div>
@endsection
