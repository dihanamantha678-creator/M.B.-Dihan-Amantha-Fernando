{{--
| The incident's message thread (C11, FR-60): the people working on it write here to coordinate.
| Oldest first, each message with who sent it and when. Shown only to IncidentPolicy::readThread.
| Also sent as the "messages" part of the live JSON, so a new message can appear without a reload.
--}}
<h2 id="messages-title" class="panel-title">Messages</h2>
{{-- Tells screen reader users about a message that arrives while the page is open (FR-63). --}}
<p class="visually-hidden" role="status" aria-live="polite" data-thread-announce></p>

@if ($incident->messages->isEmpty())
    <p class="text-secondary" data-thread-empty>No messages yet. Write here to coordinate with the departments and teams working on this incident.</p>
@else
    <ol class="thread list-unstyled" data-thread>
        @foreach ($incident->messages as $message)
            <li @class(['thread-message', 'is-mine' => $message->user_id === auth()->id()]) id="message-{{ $message->id }}">
                <p class="thread-meta">
                    <strong>{{ $message->user_id === auth()->id() ? 'You' : ($message->sender?->name ?? 'Former user') }}</strong>
                    @if ($message->sender)
                        <span class="text-secondary">{{ $message->sender->workLabel() }}</span>
                    @endif
                    <time class="thread-time" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('j M Y, g:i A') }}</time>
                </p>
                {{-- e() escapes the text first, then nl2br keeps the writer's line breaks. --}}
                <p class="thread-body">{!! nl2br(e($message->body)) !!}</p>
            </li>
        @endforeach
    </ol>
@endif

@can('postMessage', $incident)
    <form method="POST" action="{{ route('incidents.messages.store', $incident) }}" class="thread-form" data-thread-form>
        @csrf
        <label for="message-body" class="form-label">New message</label>
        <textarea name="body" id="message-body" rows="3" maxlength="2000" required
            @class(['form-control', 'is-invalid' => $errors->message->has('body')])>{{ $errors->message->any() ? old('body') : '' }}</textarea>
        @if ($errors->message->has('body'))
            <div class="invalid-feedback">{{ $errors->message->first('body') }}</div>
        @endif
        <div class="thread-form-foot">
            <span class="form-text">Everyone working on this incident can read it.</span>
            <button type="submit" class="btn btn-dark">Send message</button>
        </div>
    </form>
@else
    <p class="text-secondary small mb-0">This incident is {{ strtolower($incident->status->label()) }}, so no new messages can be written. The messages stay here as a record.</p>
@endcan
