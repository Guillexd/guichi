<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="theme-color" content="#102b49"><link rel="icon" href="{{ asset('guichi-mark.svg') }}" type="image/svg+xml">
    <title>Guichi · Cocina & Café</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body>
    <div id="app"></div>
    <script>window.restaurant = {{ Illuminate\Support\Js::from(['user' => auth()->check() ? ['id' => auth()->id(), 'name' => auth()->user()->name, 'role' => auth()->user()->getRoleNames()->first()] : null, 'demo' => app()->environment('local'), 'today' => today()->toDateString()]) }};</script>
</body>
</html>
