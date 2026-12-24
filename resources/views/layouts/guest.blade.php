<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | DMEAS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="guest-body">
    {{--
    | Layout for visitors who are not logged in (redesigned in Part 11): one big rounded card split
    | in two. The left side is a picture with what DMEAS does; the right side is the form. On phones
    | the picture becomes a short band above the form.
    --}}
    <main class="auth-shell">
        {{-- A page with a long form (register) says so, and its picture then stays in view while you scroll. --}}
        <div @class(['auth-split', 'is-long' => View::hasSection('long-form')])>
            @include('auth.partials.visual')

            <section class="auth-form">
                <div class="auth-form-inner">
                    @include('partials.flash')
                    @yield('content')
                </div>
            </section>
        </div>
    </main>
</body>
</html>
