<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Page first, product second: a browser tab truncates from the right, and
         five tabs all reading "TriageDesk" tell the reader nothing (WCAG 2.4.2). --}}
    <title>{{ isset($title) ? $title.' — '.config('app.name') : config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-page text-ink antialiased">
    <header class="border-b border-line bg-card">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
            <div class="flex items-center gap-6">
                <a href="{{ route('dashboard') }}" class="font-semibold tracking-tight">TriageDesk</a>
                @auth
                    <nav class="flex items-center gap-4 text-sm">
                        <a href="{{ route('board') }}" class="text-ink-soft hover:text-ink">{{ __('workspace.nav.board') }}</a>
                        <a href="{{ route('tickets.index') }}" class="text-ink-soft hover:text-ink">{{ __('workspace.nav.list') }}</a>
                        <a href="{{ route('triage.queue') }}" class="text-ink-soft hover:text-ink">{{ __('workspace.nav.triage_queue') }}</a>
                        @can('manage_articles')
                            <a href="{{ route('articles.index') }}" class="text-ink-soft hover:text-ink">{{ __('workspace.nav.articles') }}</a>
                        @endcan
                        @can('manage_settings')
                            <a href="{{ route('settings') }}" class="text-ink-soft hover:text-ink">{{ __('workspace.nav.settings') }}</a>
                        @endcan
                    </nav>
                @endauth
            </div>
            <div class="flex items-center gap-3 text-sm">
                <x-locale-switch />
                @auth
                    <span class="text-ink-soft">
                        {{ auth()->user()->name }} · {{ auth()->user()->role->label() }}
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-md px-3 py-1.5 font-medium text-ink-soft hover:bg-raised">
                            {{ __('auth.sign_out') }}
                        </button>
                    </form>
                @endauth
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8">
        {{ $slot }}
    </main>
</body>
</html>
