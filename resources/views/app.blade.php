<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-gg-bg [color-scheme:dark]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Icône d'onglet : le logo « gg » sur fond lime -->
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="theme-color" content="#111217">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=bricolage-grotesque:600,700|ibm-plex-sans:400,500,600|jetbrains-mono:400,500&display=swap" rel="stylesheet" />

        <!-- Analytics -->
        @if (config('services.umami.website_id'))
            <script
                defer
                src="{{ config('services.umami.script_url') }}"
                data-website-id="{{ config('services.umami.website_id') }}"
                @if (config('services.umami.domains')) data-domains="{{ config('services.umami.domains') }}" @endif
            ></script>
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-gg-body antialiased">
        @inertia
    </body>
</html>
