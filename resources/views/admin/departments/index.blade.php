@extends('layouts.app')

@section('title', 'Departments')

@section('content')
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-title mb-1">Departments</h1>
            <p class="text-muted mb-0">The authorities that receive incidents, and their response teams.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.routing.edit') }}" class="btn btn-outline-dark">
                <i class="bi bi-signpost-split" aria-hidden="true"></i> Routing rules
            </a>
            <a href="{{ route('admin.departments.create') }}" class="btn btn-dark">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Add department
            </a>
        </div>
    </header>

    <section class="panel p-0" aria-label="Departments">
        <div class="table-responsive">
            <table class="table align-middle mb-0 user-table">
                <thead>
                    <tr>
                        <th scope="col">Department</th>
                        <th scope="col">Teams available</th>
                        <th scope="col">Officers</th>
                        <th scope="col">Receives</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td>
                                <span class="fw-semibold">{{ $department->name }}</span>
                                <span class="d-block small text-muted">{{ $department->code }}@if ($department->phone), {{ $department->phone }}@endif</span>
                            </td>
                            <td>{{ $department->available_teams_count }} of {{ $department->response_teams_count }}</td>
                            <td>{{ $department->officers_count }}</td>
                            <td>
                                @if ($department->disasterTypes->isEmpty())
                                    <span class="text-warning-emphasis">Nothing yet</span>
                                @else
                                    {{ $department->disasterTypes->pluck('name')->join(', ') }}
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.departments.edit', $department) }}" class="btn btn-sm btn-outline-dark">
                                    Manage<span class="visually-hidden"> {{ $department->name }}</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
