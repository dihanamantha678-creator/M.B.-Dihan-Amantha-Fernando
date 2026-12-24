{{--
| A ring that shows a share, for the dark band at the top of a dashboard (Part 11),
| like the "68%" ring in the example video. The number in the middle and the line under it
| say the same thing in words, so the ring is never the only way to read it.
| $ring: ['done' => ..., 'total' => ...]; $word: the word under the number ("checked");
| $caption: the line under the ring; $empty: what to say when there is nothing to count.
--}}
@php
    $percent = $ring['total'] > 0 ? (int) round($ring['done'] / $ring['total'] * 100) : null;
    $circumference = 2 * M_PI * 52; // the circle's radius is 52 in a 120 by 120 box
@endphp
<figure class="hero-ring">
    <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
        <circle class="hero-ring-track" cx="60" cy="60" r="52"></circle>
        @if ($percent !== null && $percent > 0)
            <circle class="hero-ring-fill" cx="60" cy="60" r="52"
                    style="stroke-dasharray: {{ round($circumference, 2) }}; stroke-dashoffset: {{ round($circumference * (1 - $percent / 100), 2) }};"></circle>
        @endif
    </svg>
    <span class="hero-ring-value" aria-hidden="true">
        <span class="hero-ring-number">{{ $percent === null ? '–' : $percent.'%' }}</span>
        <span class="hero-ring-word">{{ $word }}</span>
    </span>
    <figcaption class="hero-ring-caption">
        @if ($percent === null)
            {{ $empty }}
        @else
            <span class="visually-hidden">{{ $percent }}% {{ $word }}: </span>
            {{-- On phones the ring is small, so the word moves out here (screen readers already heard it above). --}}
            <span class="hero-ring-caption-word" aria-hidden="true">{{ Str::ucfirst($word) }}:</span>
            {{ $caption }}
        @endif
    </figcaption>
</figure>
