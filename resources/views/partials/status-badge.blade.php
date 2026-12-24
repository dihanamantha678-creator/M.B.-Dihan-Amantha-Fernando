{{-- Coloured badge for an incident stage. Use: @include('partials.status-badge', ['status' => $incident->status]) --}}
<span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span>
