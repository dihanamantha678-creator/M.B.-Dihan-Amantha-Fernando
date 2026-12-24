<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DMEAS | Disaster Management and Emergency Alert System</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    {{-- The public front page (redesigned in Part 11): the dark ember band and what DMEAS does. --}}
    <main class="container py-4 py-lg-5">
        <a href="{{ route('home') }}" class="guest-brand mb-4">
            <span class="rail-logo" aria-hidden="true"><i class="bi bi-shield-exclamation"></i></span>
            <span class="h5 fw-bold mb-0">DMEAS</span>
        </a>

        <div class="row g-4 align-items-stretch">
            <div class="col-lg-7">
                <section class="hero h-100 mb-0 welcome-hero" aria-labelledby="welcome-title">
                    <div class="hero-text">
                        <h1 id="welcome-title" class="hero-title welcome-title">Report emergencies in seconds. Get alerts when danger is near.</h1>
                        <p class="hero-lead">Send a report about a flood, landslide, fire or other emergency with a photo and your
                            location. Get an alert when a disaster is near your home, and follow the response as it happens.</p>
                        <div class="hero-actions">
                            <a href="{{ route('register') }}" class="btn btn-accent btn-lg">Create an account</a>
                            <a href="{{ route('login') }}" class="btn btn-ghost-light btn-lg">Log in</a>
                        </div>
                    </div>
                </section>
            </div>
            <div class="col-lg-5">
                <section class="panel h-100" aria-labelledby="features-title">
                    <h2 id="features-title" class="panel-title">What DMEAS does</h2>
                    <ul class="feed">
                        <li class="feed-item"><span class="feed-icon is-alert"><i class="bi bi-megaphone" aria-hidden="true"></i></span>
                            <p class="feed-title fw-medium">Report a disaster with photos and GPS location</p></li>
                        <li class="feed-item"><span class="feed-icon"><i class="bi bi-bell" aria-hidden="true"></i></span>
                            <p class="feed-title fw-medium">Real-time alerts for people nearby</p></li>
                        <li class="feed-item"><span class="feed-icon"><i class="bi bi-diagram-3" aria-hidden="true"></i></span>
                            <p class="feed-title fw-medium">Automatic routing to Police, Fire, DMC, Hospitals and Local Government</p></li>
                        <li class="feed-item"><span class="feed-icon"><i class="bi bi-map" aria-hidden="true"></i></span>
                            <p class="feed-title fw-medium">Live map of incidents, shelters and response teams</p></li>
                    </ul>
                </section>
            </div>
        </div>
    </main>
</body>
</html>
