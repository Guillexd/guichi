<!doctype html>
<html lang="es-PE">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="theme-color" content="#0d2335"><link rel="icon" href="{{ asset('guichi-mark.svg') }}" type="image/svg+xml">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/guichi-180.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Guichi · Cocina & Café</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body>
    <div id="app"></div>
    <script>window.restaurant = {{ Illuminate\Support\Js::from(['user' => auth()->check() ? ['id' => auth()->id(), 'name' => auth()->user()->name, 'role' => auth()->user()->getRoleNames()->first()] : null, 'justSignedIn' => auth()->check() && session('just_signed_in', false), 'demo' => app()->environment('local'), 'today' => today()->toDateString(), 'timezone' => config('app.timezone')]) }};</script>
</body>
</html>
