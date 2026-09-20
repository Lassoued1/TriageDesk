<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- See the app layout: the page name leads, the product name follows. --}}
    <title>{{ isset($title) ? $title.' — '.config('app.name') : config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-page text-ink antialiased">
    {{-- The switch sits above the fold on the login and contact screens: it is
         the first thing a French visitor needs and the last place they would
         think to look for it after signing in (FR-6.3, S1). --}}
    <div class="flex justify-end px-4 py-3">
        <x-locale-switch />
    </div>

    <main class="flex min-h-full flex-col items-center justify-center px-4 py-12">
        {{ $slot }}
    </main>
</body>
</html>
