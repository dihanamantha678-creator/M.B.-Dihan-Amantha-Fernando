{{--
| "Share with another department" (FR-64). IncidentPolicy::share() decides who sees it.
| The list holds only departments that don't have the incident yet. It is a live part, so when
| another officer shares it first, that department drops out of the list here too.
--}}
<section class="panel decision-panel mb-4" aria-labelledby="share-title">
    <h2 id="share-title" class="panel-title">Share with another department</h2>

    @if ($departmentsToShare->isEmpty())
        <p class="small mb-0">Every department already has this incident.</p>
    @else
        <p class="small">
            For help the automatic routing did not ask for. The department's officers are told, and
            the incident appears in their Incidents list, so they can send teams.
        </p>

        <form method="POST" action="{{ route('incidents.shares.store', $incident) }}"
              data-confirm="Share incident #{{ $incident->id }} with this department? It can't be taken back.">
            @csrf
            <label for="share-department" class="form-label">Department</label>
            <select id="share-department" name="department_id" required
                    @class(['form-select', 'mb-2', 'is-invalid' => $errors->share->has('department_id')])>
                <option value="" disabled @selected(! old('department_id'))>Choose a department</option>
                @foreach ($departmentsToShare as $department)
                    <option value="{{ $department->id }}" @selected((int) old('department_id') === $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            @error('department_id', 'share') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror

            <label for="share-note" class="form-label">Why they are needed (optional)</label>
            <textarea id="share-note" name="share_note" rows="2" maxlength="500" aria-describedby="share-note-help"
                      placeholder="For example: shop owners need a shelter for tonight"
                      @class(['form-control', 'is-invalid' => $errors->share->has('share_note')])>{{ old('share_note') }}</textarea>
            <div id="share-note-help" class="form-text mb-2">Their officers see this. The person who reported it does not.</div>
            @error('share_note', 'share') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror

            <button type="submit" class="btn btn-outline-dark w-100">
                <i class="bi bi-share" aria-hidden="true"></i> Share incident
            </button>
        </form>
    @endif
</section>
