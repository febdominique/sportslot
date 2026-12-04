<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $code }} — {{ $title }} | SportSlot</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.ico') }}">

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="font-sans antialiased bg-slate-50 text-slate-900">
        <main class="flex min-h-screen items-center justify-center px-4 py-12">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
                <p class="text-sm font-bold uppercase tracking-widest text-emerald-600">
                    Error {{ $code }}
                </p>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">
                    {{ $title }}
                </h1>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">
                    {{ $message }}
                </p>
                <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                    <a href="{{ url('/') }}"
                       class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">
                        Kembali ke Beranda
                    </a>
                    <button type="button" onclick="window.history.back()"
                       class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Halaman Sebelumnya
                    </button>
                </div>
            </div>
        </main>
    </body>
</html>
