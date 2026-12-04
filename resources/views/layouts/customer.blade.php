<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name', 'SportSlot') }}</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-50 text-slate-900">
        <a href="#main-content"
           class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-emerald-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg">
            Lewati ke konten utama
        </a>
        <div class="min-h-screen flex flex-col">
            <nav x-data="{ open: false }" class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="flex h-16 items-center justify-between">
                        <div class="flex items-center gap-8">
                            <a href="{{ route('home') }}" class="flex items-center gap-2 font-bold text-lg text-emerald-700">
                                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-600 text-sm text-white">SS</span>
                                <span>SportSlot</span>
                            </a>

                            <div class="hidden sm:flex sm:items-center sm:gap-6">
                                <a href="{{ route('fields.index') }}"
                                   @if(request()->routeIs('fields.*')) aria-current="page" @endif
                                   class="rounded-md px-1 py-0.5 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 {{ request()->routeIs('fields.*') ? 'text-emerald-700 font-semibold' : 'text-slate-600 hover:text-slate-900' }}">
                                    Lapangan
                                </a>
                                <a href="{{ route('bookings.index') }}"
                                   @if(request()->routeIs('bookings.*')) aria-current="page" @endif
                                   class="rounded-md px-1 py-0.5 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 {{ request()->routeIs('bookings.*') ? 'text-emerald-700 font-semibold' : 'text-slate-600 hover:text-slate-900' }}">
                                    Booking Saya
                                </a>
                                @if (auth()->user()?->isAdmin())
                                    <a href="{{ route('admin.dashboard') }}"
                                       class="rounded-md px-1 py-0.5 text-sm font-medium text-indigo-600 hover:text-indigo-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                        Panel Admin
                                    </a>
                                @endif
                            </div>
                        </div>

                        <div class="hidden sm:flex sm:items-center sm:gap-4">
                            <x-dropdown align="right" width="48">
                                <x-slot name="trigger">
                                    <button type="button"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                        <span>{{ auth()->user()->name }}</span>
                                        <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </x-slot>

                                <x-slot name="content">
                                    <x-dropdown-link :href="route('profile.edit')">
                                        Profil Saya
                                    </x-dropdown-link>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <x-dropdown-link :href="route('logout')"
                                            onclick="event.preventDefault(); this.closest('form').submit();">
                                            Keluar
                                        </x-dropdown-link>
                                    </form>
                                </x-slot>
                            </x-dropdown>
                        </div>

                        <div class="flex items-center sm:hidden">
                            <button type="button" @click="open = !open"
                                :aria-expanded="open.toString()"
                                aria-controls="mobile-nav-menu"
                                aria-label="Buka menu navigasi"
                                class="inline-flex items-center justify-center rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                    <path :class="{'hidden': open, 'inline-flex': !open}" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                    <path :class="{'hidden': !open, 'inline-flex': open}" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="mobile-nav-menu" x-show="open" x-cloak class="border-t border-slate-200 bg-white sm:hidden">
                    <div class="space-y-1 px-4 py-3">
                        <a href="{{ route('fields.index') }}"
                           @if(request()->routeIs('fields.*')) aria-current="page" @endif
                           class="block rounded-lg px-3 py-2.5 text-base font-medium {{ request()->routeIs('fields.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-700 hover:bg-slate-50' }}">
                            Lapangan
                        </a>
                        <a href="{{ route('bookings.index') }}"
                           @if(request()->routeIs('bookings.*')) aria-current="page" @endif
                           class="block rounded-lg px-3 py-2.5 text-base font-medium {{ request()->routeIs('bookings.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-700 hover:bg-slate-50' }}">
                            Booking Saya
                        </a>
                        @if (auth()->user()?->isAdmin())
                            <a href="{{ route('admin.dashboard') }}"
                               class="block rounded-lg px-3 py-2 text-base font-medium text-indigo-600 hover:bg-indigo-50">
                                Panel Admin
                            </a>
                        @endif
                    </div>

                    <div class="border-t border-slate-200 px-4 py-3">
                        <div class="text-sm font-semibold text-slate-800">{{ auth()->user()->name }}</div>
                        <div class="text-xs text-slate-500">{{ auth()->user()->email }}</div>
                        <div class="mt-3 space-y-1">
                            <a href="{{ route('profile.edit') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                Profil Saya
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full rounded-lg px-3 py-2 text-start text-sm text-rose-600 hover:bg-rose-50">
                                    Keluar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </nav>

            @isset($header)
                <header class="border-b border-slate-200 bg-white">
                    <div class="mx-auto max-w-7xl px-4 py-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8 focus:outline-none">
                <div class="mb-4 empty:hidden">
                    <x-flash-messages />
                </div>

                {{ $slot }}
            </main>

            <footer class="border-t border-slate-200 bg-white py-4 text-center text-xs text-slate-500">
                &copy; {{ date('Y') }} SportSlot. Reservasi Lapangan Futsal &amp; Badminton.
            </footer>
        </div>
    </body>
</html>
