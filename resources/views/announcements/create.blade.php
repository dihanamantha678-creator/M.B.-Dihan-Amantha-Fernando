@extends('layouts.app')

@section('title', 'Send an announcement')

@section('content')
    <p class="mb-2">
        <a href="{{ route('announcements.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> All announcements</a>
    </p>
    <h1 class="page-title mb-1">Send an announcement</h1>
    <p class="text-muted mb-4">
        It reaches everyone in the departments you choose: on their dashboard and bell, and by email,
        text message and push notification. Government officers and admins see every announcement.
    </p>

    <form method="POST" action="{{ route('announcements.store') }}" class="panel announcement-form">
        @csrf

        <div class="mb-3">
            <label for="to" class="form-label">Send to</label>
            <select name="to" id="to" @class(['form-select', 'is-invalid' => $errors->has('to')]) required>
                <option value="all" @selected(old('to', 'all') === 'all')>All departments</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected(old('to') === (string) $department->id)>{{ $department->name }} only</option>
                @endforeach
            </select>
            @error('to') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="title" class="form-label">Title</label>
            <input type="text" name="title" id="title" value="{{ old('title') }}" maxlength="120" required
                @class(['form-control', 'is-invalid' => $errors->has('title')])>
            <div class="form-text">Say what it is about, for example "Heavy rain warning for the Western Province".</div>
            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="body" class="form-label">Message</label>
            <textarea name="body" id="body" rows="6" maxlength="2000" required
                @class(['form-control', 'is-invalid' => $errors->has('body')])>{{ old('body') }}</textarea>
            <div class="form-text">Up to 2,000 characters. The text message carries the title and the first part of this.</div>
            @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <button type="submit" class="btn btn-dark">Send announcement</button>
    </form>
@endsection
