<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="auth-shell">
        <main class="auth-wrap">
            <a href="{{ route('home') }}" class="auth-brand" wire:navigate>
                <img src="{{ asset('brand/logo.png') }}" alt="" class="auth-brand-logo" width="56" height="56">
                <span class="auth-brand-name">{{ config('app.name', 'Subdomain Guard') }}</span>
            </a>

            <section class="auth-card">
                {{ $slot }}
            </section>

            <p class="auth-foot">Akses khusus operator terdaftar</p>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
