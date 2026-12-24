@props(['title', 'lead' => null])
{{--
| The dark ember-red band at the top of every dashboard (Part 11): who you are, what needs you now,
| and the main actions. The buttons go between <x-hero> and </x-hero>. A page can put its own
| box on the right with <x-slot:aside>; otherwise the right side shows today's date.
--}}
<section {{ $attributes->merge(['class' => 'hero']) }} aria-labelledby="hero-title">
    <div class="hero-text">
        <h1 id="hero-title" class="hero-title">{{ $title }}</h1>
        @if ($lead)
            <p class="hero-lead">{{ $lead }}</p>
        @endif
        @if ($slot->isNotEmpty())
            <div class="hero-actions">{{ $slot }}</div>
        @endif
    </div>
    @isset($aside)
        {{ $aside }}
    @else
        {{-- Only decoration: the date is also written in the top bar. --}}
        <div class="hero-date" aria-hidden="true">
            <span class="hero-date-day">{{ now()->format('j') }}</span>
            <span class="hero-date-month">{{ now()->format('F Y') }}</span>
        </div>
    @endisset
</section>
