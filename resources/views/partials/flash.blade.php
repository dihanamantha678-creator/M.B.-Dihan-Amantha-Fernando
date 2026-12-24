{{-- One-off messages after an action. Controllers set them with ->with('status' | 'warning' | 'error', '...'). --}}
@foreach (['status' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $style)
    @if (session($key))
        <div class="alert alert-{{ $style }} alert-dismissible fade show" role="alert" data-flash>
            {{ session($key) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
@endforeach
