<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' — ' : '' }}Admin SportSlot</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-100 text-slate-900">
        @php
            $navItems = [
                ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard'],
                ['label' => 'Lapangan', 'route' => 'admin.fields.index', 'active' => 'admin.fields.*'],
                ['label' => 'Blokir Slot', 'route' => 'admin.blocked-slots.index', 'active' => 'admin.blocked-slots.*'],
                ['label' => 'Kelola Booking', 'route' => 'admin.bookings.index', 'active' => 'admin.bookings.*'],
            ];
        @endphp

        <div x-data="{ sidebarOpen: false }" class="min-h-screen lg:flex">
            <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
                class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>

            <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
                class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-slate-900 text-slate-100 transition-transform duration-200 lg:static lg:translate-x-0">
                <div class="flex h-16 items-center justify-between border-b border-slate-800 px-5">
                    <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 font-bold text-white">
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-500 text-sm">SS</span>
                        <span>SportSlot Admin</span>
                    </a>
                    <button type="button" @click="sidebarOpen = false" class="rounded p-1 text-slate-400 hover:text-white lg:hidden">
                        &times;
                    </button>
                </div>

                <nav class="flex-1 space-y-1 px-3 py-4">
                    @foreach ($navItems as $item)
                        <a href="{{ route($item['route']) }}"
                           class="block rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs($item['active']) ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="border-t border-slate-800 p-4 text-sm">
                    <div class="font-medium text-white">{{ auth()->user()->name }}</div>
                    <div class="text-xs text-slate-400">{{ auth()->user()->email }}</div>
                    <div class="mt-3 flex items-center gap-3">
                        <a href="{{ route('fields.index') }}" class="text-xs text-emerald-400 hover:text-emerald-300">
                            Mode Customer
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="text-xs text-rose-400 hover:text-rose-300">
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </aside>

            <div class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6 lg:px-8">
                    <div class="flex items-center gap-3">
                        <button type="button" @click="sidebarOpen = true" aria-label="Buka sidebar admin"
                            class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>
                        <div class="text-base font-semibold text-slate-800 sm:text-lg">
                            {{ $header ?? 'Panel Admin' }}
                        </div>
                    </div>

                    <span class="rounded-full bg-slate-900 px-3 py-1 text-xs font-medium text-white">
                        Admin
                    </span>
                </header>

                <main class="flex-1 p-4 sm:p-6 lg:p-8">
                    <div class="mb-4 empty:hidden">
                        <x-flash-messages />
                    </div>

                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
