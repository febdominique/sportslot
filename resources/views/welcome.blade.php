<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'SportSlot') }} — Booking Lapangan Olahraga Online</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-50 text-slate-900">
        <div class="min-h-screen flex flex-col">
            <header class="border-b border-slate-200 bg-white">
                <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
                    <a href="{{ route('home') }}" class="flex items-center gap-2 font-bold text-lg text-emerald-700">
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-600 text-sm text-white">SS</span>
                        <span>SportSlot</span>
                    </a>

                    <nav class="flex items-center gap-3">
                        @auth
                            <a href="{{ route(auth()->user()->homeRouteName()) }}"
                               class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                                {{ auth()->user()->isAdmin() ? 'Panel Admin' : 'Lihat Lapangan' }}
                            </a>
                        @else
                            <a href="{{ route('login') }}"
                               class="rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">
                                Masuk
                            </a>
                            <a href="{{ route('register') }}"
                               class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                                Daftar
                            </a>
                        @endauth
                    </nav>
                </div>
            </header>

            <main class="flex-1">
                <section class="bg-gradient-to-br from-emerald-700 via-emerald-600 to-teal-700 text-white">
                    <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
                        <div class="max-w-2xl">
                            <span class="inline-block rounded-full bg-white/15 px-3 py-1 text-xs font-semibold uppercase tracking-wide">
                                Futsal &amp; Badminton • 08:00 – 23:00 WIB
                            </span>
                            <h1 class="mt-4 text-3xl font-bold tracking-tight sm:text-5xl">
                                Booking Lapangan Olahraga Tanpa Ribet
                            </h1>
                            <p class="mt-4 text-base text-emerald-50 sm:text-lg">
                                Cek jadwal kosong secara real-time, pilih durasi 1–3 jam, bayar online instan, dan unduh invoice resmi langsung dari ponsel Anda.
                            </p>
                            <div class="mt-8 flex flex-wrap gap-3">
                                @auth
                                    <a href="{{ route(auth()->user()->homeRouteName()) }}"
                                       class="rounded-lg bg-white px-5 py-3 text-sm font-semibold text-emerald-700 shadow-sm hover:bg-emerald-50">
                                        {{ auth()->user()->isAdmin() ? 'Buka Dashboard Admin' : 'Cari Slot Tersedia' }}
                                    </a>
                                @else
                                    <a href="{{ route('register') }}"
                                       class="rounded-lg bg-white px-5 py-3 text-sm font-semibold text-emerald-700 shadow-sm hover:bg-emerald-50">
                                        Mulai Booking Sekarang
                                    </a>
                                    <a href="{{ route('login') }}"
                                       class="rounded-lg border border-white/40 px-5 py-3 text-sm font-semibold text-white hover:bg-white/10">
                                        Sudah Punya Akun
                                    </a>
                                @endauth
                            </div>
                        </div>
                    </div>
                </section>

                <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
                    <div class="grid gap-6 sm:grid-cols-3">
                        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 class="text-base font-semibold text-slate-900">Jadwal Real-Time</h2>
                            <p class="mt-2 text-sm text-slate-600">
                                Status slot tersedia, terisi, dan diblokir selalu akurat dengan sistem anti double-booking.
                            </p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 class="text-base font-semibold text-slate-900">Pembayaran Instan</h2>
                            <p class="mt-2 text-sm text-slate-600">
                                Bayar cepat via QRIS, Virtual Account, atau e-wallet melalui Midtrans Snap dalam hitungan detik.
                            </p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 class="text-base font-semibold text-slate-900">Invoice PDF Otomatis</h2>
                            <p class="mt-2 text-sm text-slate-600">
                                Bukti transaksi dan detail jadwal tersimpan rapi di riwayat booking dan siap diunduh kapan saja.
                            </p>
                        </div>
                    </div>
                </section>
            </main>

            <footer class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500">
                &copy; {{ date('Y') }} SportSlot. Sistem Reservasi Lapangan Futsal &amp; Badminton.
            </footer>
        </div>
    </body>
</html>
