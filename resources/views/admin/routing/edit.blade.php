@extends('layouts.app')

@section('title', 'Routing rules')

@section('content')
    {{-- After a failed save, show what the admin ticked, not what is saved. --}}
    @php($submitted = old('rules'))
    @php($typeErrors = $types->filter(fn ($type) => $errors->has("rules.{$type->id}")))

    <a href="{{ route('admin.departments.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Departments</a>
    <h1 class="page-title mt-2 mb-1">Routing rules</h1>
    <p class="text-muted mb-4">
        When a report is verified, it is sent to every department ticked for its disaster type.
        A change applies to incidents verified from now on: incidents already sent stay with their departments.
    </p>

    @if ($typeErrors->isNotEmpty())
        <div class="alert alert-danger" role="alert">
            {{ $typeErrors->map(fn ($type) => $errors->first("rules.{$type->id}"))->join(' ') }} Nothing was saved.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.routing.update') }}">
        @csrf
        @method('PUT')

        <section class="panel p-0 mb-3">
            <div class="table-responsive">
                <table class="table align-middle mb-0 routing-table">
                    <caption class="visually-hidden">Which departments receive each disaster type</caption>
                    <thead>
                        <tr>
                            <th scope="col">Disaster type</th>
                            @foreach ($departments as $department)
                                <th scope="col" class="text-center">{{ $department->name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($types as $type)
                            @php($ticked = $submitted !== null
                                ? array_map('intval', $submitted[$type->id] ?? [])
                                : $type->departments->pluck('id')->all())
                            <tr @class(['table-danger' => $errors->has("rules.{$type->id}")])>
                                <th scope="row">{{ $type->name }}</th>
                                @foreach ($departments as $department)
                                    @php($id = "rule-{$type->id}-{$department->id}")
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input" id="{{ $id }}"
                                               name="rules[{{ $type->id }}][]" value="{{ $department->id }}"
                                               @checked(in_array($department->id, $ticked, true))>
                                        <label class="visually-hidden" for="{{ $id }}">Send {{ $type->name }} to {{ $department->name }}</label>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- FR-32 wants all five authorities covered. Not blocked, because an admin may be setting up a new department. --}}
        @if ($unused->isNotEmpty())
            <p class="location-warning">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                @php($names = $unused->pluck('name')->join(', ', ' and '))
                {{ $unused->count() === 1
                    ? "{$names} receives no disaster types, so its officers get no new incidents."
                    : "{$names} receive no disaster types, so their officers get no new incidents." }}
            </p>
        @endif

        <button type="submit" class="btn btn-dark">Save routing rules</button>
    </form>
@endsection
