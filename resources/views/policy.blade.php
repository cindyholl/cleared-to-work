<!DOCTYPE html>
<html lang="en-CA">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @php
            $policyCanonical = \App\Support\PublicPageSeo::canonical(url()->current());
            $policyImage = \App\Support\PublicPageSeo::canonical(url('/images/link-preview-1200x630.jpg'));
        @endphp
        <title>@yield('title') - ClearedToWork</title>
        <meta name="description" content="@yield('description')">
        <link rel="canonical" href="{{ $policyCanonical }}">
        <meta property="og:title" content="@yield('title') - ClearedToWork">
        <meta property="og:description" content="@yield('description')">
        <meta property="og:url" content="{{ $policyCanonical }}">
        <meta property="og:image" content="{{ $policyImage }}">
        <meta property="og:type" content="website">
        <meta name="twitter:card" content="summary_large_image">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @vite(['resources/css/app.css'])
    </head>
    <body>
        <div class="home-page policy-page">
            <header class="policy-header">
                <a href="{{ route('home') }}">ClearedToWork</a>
            </header>
            <main class="policy-main">
                @yield('content')
            </main>
            <footer class="home-footer">
                <div class="home-footer-row">
                    <a href="{{ route('home') }}">ClearedToWork</a>
                    <nav aria-label="Footer">
                        <a href="{{ route('privacy') }}">Privacy</a>
                        <a href="{{ route('terms') }}">Terms of use</a>
                    </nav>
                </div>
            </footer>
        </div>
    </body>
</html>
