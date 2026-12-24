{{--
| The picture side of the log-in pages (Part 11): a forest fire photo with the three messages about
| what DMEAS does.
| Nothing on it moves: a disaster system should feel calm and load fast.
--}}
<section class="auth-visual" aria-label="What DMEAS does">
    {{--
    | The photo: a forest fire, cropped to the flames and trees (public/images/login-wildfire.jpg).
    | alt="" because it is decoration; the words below say what DMEAS does. Over it: the fire's
    | glow and a dark shade at the top and bottom so the white words stay readable.
    --}}
    <img class="auth-photo" src="{{ asset('images/login-wildfire.jpg') }}" alt="" width="700" height="350"
         decoding="async" fetchpriority="high">
    <div class="auth-glow" aria-hidden="true"></div>
    <div class="auth-shade" aria-hidden="true"></div>

    <a href="{{ route('home') }}" class="auth-brand">
        <span class="rail-logo" aria-hidden="true"><i class="bi bi-shield-exclamation"></i></span>
        <span>DMEAS</span>
    </a>

    <div class="auth-message">
        <p class="auth-message-title">Report an emergency in seconds</p>
        <p class="auth-message-text">Send a photo and your location. An officer checks it and the right departments are told at once.</p>
    </div>
</section>
