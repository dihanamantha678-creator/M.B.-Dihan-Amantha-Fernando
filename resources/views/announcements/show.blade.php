@extends('layouts.app')

@section('title', $announcement->title)

@section('content')
    <p class="mb-2">
        <a href="{{ route('announcements.index') }}" class="back-link"><i class="bi bi-arrow-left" aria-hidden="true"></i> All announcements</a>
    </p>

    <article class="panel announcement">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <h1 class="page-title mb-0">
                <i class="bi bi-megaphone" aria-hidden="true"></i> {{ $announcement->title }}
            </h1>
            <span class="badge text-bg-light border">To: {{ $announcement->audienceLabel() }}</span>
        </div>
        <p class="report-meta mb-3">
            From {{ $announcement->sender?->name ?? 'a former user' }}@if ($announcement->sender), {{ $announcement->sender->workLabel() }}@endif.
            {{ $announcement->created_at->format('j M Y, g:i A') }} ({{ $announcement->created_at->diffForHumans() }}).
        </p>
        {{-- e() escapes the text first, then nl2br keeps the writer's line breaks. --}}
        <div class="announcement-body">{!! nl2br(e($announcement->body)) !!}</div>
    </article>
@endsection
