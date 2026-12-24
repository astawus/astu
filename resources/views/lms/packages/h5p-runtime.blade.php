<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/h5p-standalone/styles/h5p.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/h5p-runtime.css') }}">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<main id="main-content" class="h5p-runtime-shell" tabindex="-1">
    <h1 class="iems-visually-hidden">{{ $title }}</h1>
    <div class="h5p-content" data-content-id="0"></div>
    <noscript>This H5P activity requires JavaScript to run.</noscript>
</main>
<script id="iems-h5p-config" type="application/json" nonce="{{ $nonce }}">{!! $integrationJson !!}</script>
<script src="{{ asset('assets/h5p-player.js') }}"></script>
<script src="{{ asset('vendor/h5p-standalone/frame.bundle.js') }}"></script>
@foreach ($scriptUrls as $scriptUrl)
    <script src="{{ $scriptUrl }}"></script>
@endforeach
<script src="{{ asset('assets/h5p-bridge.js') }}"></script>
</body>
</html>
