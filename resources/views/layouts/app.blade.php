<!DOCTYPE html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="guard-shell{{ request()->routeIs('dashboard') ? ' guard-shell-home' : '' }}">
<a class="guard-skip" href="#konten">Langsung ke konten</a>
<header class="guard-header">
<a class="guard-brand" href="{{ route('dashboard') }}"><flux:icon.shield-check aria-hidden="true" />AI Subdomain Guard</a>
<nav class="guard-nav" aria-label="Navigasi utama">
@foreach ([['dashboard','dashboard','Ringkasan'],['targets.index','targets.*','Target'],['public-schedule.show','public-schedule.*','Jadwal Otomatis'],['scans.index','scans.*','Riwayat scan'],['reports.index','reports.*','Laporan']] as [$route,$pattern,$label])
    <a href="{{ route($route) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
<details class="guard-account"><summary aria-label="Menu akun {{ auth()->user()->name }}">{{ auth()->user()->initials() }}</summary>
<div><strong>{{ auth()->user()->name }}</strong><a href="{{ route('contacts.edit') }}">Kontak PIC WA</a><a href="{{ route('profile.edit') }}">Pengaturan</a>
<form method="POST" action="{{ route('logout') }}">@csrf<button data-test="logout-button">Keluar</button></form></div></details>
</header>
<main id="konten" class="{{ request()->routeIs('dashboard') ? 'guard-home' : 'guard-page' }}">{{ $slot }}</main>
@persist('toast')<flux:toast.group><flux:toast /></flux:toast.group>@endpersist
@fluxScripts
</body></html>
