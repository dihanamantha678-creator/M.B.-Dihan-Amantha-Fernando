{{--
| The 4 newest alerts and updates for this person (Part 11), like the Alerts page but short.
| A data-live-part, so a new one appears without a reload. Unread ones say "New" in words.
--}}
<section class="panel" aria-labelledby="latest-alerts-title" data-live-part="latest-alerts">
    <div class="panel-head">
        <h2 id="latest-alerts-title" class="panel-title">Latest alerts</h2>
        <a href="{{ route('alerts.index') }}" class="btn btn-sm btn-outline-dark">See all</a>
    </div>
    @if ($latestAlerts->isEmpty())
        <p class="text-muted mb-0">No alerts yet. Alerts, updates and messages for you appear here.</p>
    @else
        <ul class="feed">
            @foreach ($latestAlerts as $note)
                @php
                    $icon = match ($note->type) {
                        'alert' => 'bi-exclamation-triangle-fill',
                        'message' => 'bi-chat-text',
                        'announcement' => 'bi-megaphone',
                        'shared' => 'bi-share',
                        default => 'bi-arrow-repeat',
                    };
                @endphp
                <li class="feed-item">
                    <span @class(['feed-icon', 'is-alert' => $note->type === 'alert'])><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                    <div class="feed-text">
                        <p class="feed-title">
                            {{ $note->data['title'] ?? 'Update' }}
                            @if ($note->read_at === null) <span class="badge text-bg-dark">New</span> @endif
                        </p>
                        <p class="feed-meta">{{ $note->created_at->diffForHumans() }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
