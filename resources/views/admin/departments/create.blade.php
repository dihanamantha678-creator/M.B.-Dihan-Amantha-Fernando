@extends('layouts.app')

@section('title', 'Add a department')

@section('content')
    <a href="{{ route('admin.departments.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> Departments</a>
    <h1 class="page-title mt-2 mb-1">Add a department</h1>
    <p class="text-muted mb-4">After adding it, add its response teams and choose which disaster types it receives.</p>

    <div class="row">
        <div class="col-lg-8">
            <form method="POST" action="{{ route('admin.departments.store') }}" class="panel" novalidate>
                @include('admin.departments.partials.form')
                <button type="submit" class="btn btn-dark">Add department</button>
            </form>
        </div>
    </div>
@endsection
