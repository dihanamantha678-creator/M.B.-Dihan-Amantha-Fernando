{{-- The main civilian action. It becomes a live link as soon as the report form route (C03) exists. --}}
<div class="report-action">
    @if ($canReport)
        <a href="{{ route('incidents.create') }}" class="btn btn-report">
            <i class="bi bi-megaphone-fill" aria-hidden="true"></i> Report an emergency
        </a>
    @else
        <button type="button" class="btn btn-report" disabled>
            <i class="bi bi-megaphone-fill" aria-hidden="true"></i> Report an emergency
        </button>
        <p class="small text-muted mt-2 mb-0">Online reporting is being set up. In an emergency, call 119.</p>
    @endif
</div>
