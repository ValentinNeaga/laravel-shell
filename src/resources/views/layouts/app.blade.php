<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">

    <title>Laravel Shell</title>

    <!-- Styles -->
    <link href="{{ \Jakyeru\LaravelShell\Http\Controllers\AssetController::url('xterm.css') }}" rel="stylesheet">
    <link href="{{ \Jakyeru\LaravelShell\Http\Controllers\AssetController::url('terminal.css') }}" rel="stylesheet">
    @livewireStyles
</head>
<body style="background-color: {{ config('laravel-shell.terminal.colors.background', '#16181d') }};">
    {{ $slot }}
    <!-- Scripts -->
    @livewireScripts
    <script src="{{ \Jakyeru\LaravelShell\Http\Controllers\AssetController::url('xterm.js') }}"></script>
    <script src="{{ \Jakyeru\LaravelShell\Http\Controllers\AssetController::url('terminal.js') }}"></script>
</body>
</html>
