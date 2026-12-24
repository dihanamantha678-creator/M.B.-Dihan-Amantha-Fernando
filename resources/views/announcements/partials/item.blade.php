{{--
| One announcement in a list (FR-62). New until this person opens it: a thick left edge and a
| "New" badge, so it stands out without relying on colour alone. $announcement->opened comes
| from Announcement::withOpenedBy().
--}}
@php($new = ! $announcement->opened)

<li @class(['alert-item', 'is-announcement', 'is-unread' => $new])>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <h2 class="alert-title">
            <i class="bi bi-megaphone" aria-hidden="true"></i>
            <a href="{{ route('announcements.show', $announcement) }}" class="announcement-link">{{ $announcement->title }}</a>
        </h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if ($new) <span class="badge text-bg-dark">New</span> @endif
            <span class="badge text-bg-light border">{{ $announcement->audienceLabel() }}</span>
        </div>
    </div>
    @if (! ($short ?? false))
        <p class="mb-2">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($announcement->body), 220) }}</p>
    @endif
    <p class="report-meta">
        From {{ $announcement->sender?->name ?? 'a former user' }}@if ($announcement->sender), {{ $announcement->sender->workLabel() }}@endif.
        {{ $announcement->created_at->format('j M Y, g:i A') }} ({{ $announcement->created_at->diffForHumans() }}).
    </p>
</li>
