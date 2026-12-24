{{-- Coloured badge for severity 1-5. Use: @include('partials.severity-badge', ['severity' => $incident->severity]) --}}
<span class="badge" style="background-color: {{ $severity->colour() }};">{{ $severity->value }} {{ $severity->label() }}</span>
