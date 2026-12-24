@extends('layouts.app')

@section('title', 'Add staff account')

@section('content')
    <a href="{{ route('admin.users.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> All users</a>
    <h1 class="page-title mt-2 mb-1">Add staff account</h1>
    <p class="text-muted mb-4">For responders and officers. Civilians create their own accounts.</p>

    <div class="row">
        <div class="col-lg-8">
            <form method="POST" action="{{ route('admin.users.store') }}" class="panel" novalidate>
                @include('admin.users.partials.form', ['isSelf' => false])

                <p class="form-note">
                    <i class="bi bi-envelope" aria-hidden="true"></i>
                    They'll get an email with a link to set their own password. You won't see or choose it.
                </p>

                <button type="submit" class="btn btn-dark">Create account and send email</button>
            </form>
        </div>
    </div>
@endsection
