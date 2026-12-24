{{--
| The latest announcements for this person (FR-62), on every staff dashboard. New ones stay
| highlighted until opened. A data-live-part, so a new one appears without a reload.
--}}
<section class="panel mb-4" aria-labelledby="announcements-title" data-live-part="announcements">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 id="announcements-title" class="panel-title mb-0">
            Announcements
            @if ($newAnnouncements > 0)
                <span class="badge text-bg-dark align-middle">{{ $newAnnouncements }} new</span>
            @endif
        </h2>
        <div class="d-flex flex-wrap gap-2">
            @can('create', App\Models\Announcement::class)
                <a href="{{ route('announcements.create') }}" class="btn btn-sm btn-dark">
                    <i class="bi bi-megaphone" aria-hidden="true"></i> Send one
                </a>
            @endcan
            <a href="{{ route('announcements.index') }}" class="btn btn-sm btn-outline-dark">See all</a>
        </div>
    </div>

    @if ($announcements->isEmpty())
        <p class="text-muted mb-0">No announcements yet.</p>
    @else
        <ul class="list-unstyled mb-0">
            @foreach ($announcements as $announcement)
                @include('announcements.partials.item', ['short' => true])
            @endforeach
        </ul>
    @endif
</section>
