<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <style>
            html {
                background-color: #ffffff;
                color-scheme: light;
            }
        </style>

        @php
            $seoTitle = $pageTitle ?? 'ClearedToWork';
            $seoDescription = $pageDescription ?? 'Audio safety training and WHMIS basics for Ontario construction and trade teams. Workers can listen on a phone, then answer short questions. The company keeps the record.';
            $seoImage = \App\Support\PublicPageSeo::canonical(url('/images/link-preview-1200x630.jpg'));
            $seoIndex = \App\Support\PublicPageSeo::shouldIndex(request());
        @endphp

        <meta name="description" content="{{ $seoDescription }}">
        @unless ($seoIndex)
            <meta name="robots" content="noindex, nofollow">
        @endunless
        @isset($pageCanonical)
            <link rel="canonical" href="{{ $pageCanonical }}">
            <meta property="og:url" content="{{ $pageCanonical }}">
        @endisset
        <meta property="og:title" content="{{ $seoTitle }}">
        <meta property="og:description" content="{{ $seoDescription }}">
        <meta property="og:image" content="{{ $seoImage }}">
        <meta property="og:type" content="website">
        <meta property="og:locale" content="en_CA">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seoTitle }}">
        <meta name="twitter:description" content="{{ $seoDescription }}">
        <meta name="twitter:image" content="{{ $seoImage }}">
        @isset($pageJsonLd)
            <script type="application/ld+json">{!! json_encode($pageJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endisset
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $seoTitle }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        @isset($pageFallback)
            <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}</script>
            <div id="app">
                @include($pageFallback, $pageFallbackData)
            </div>
        @else
            <x-inertia::app />
        @endisset
    </body>
</html>
