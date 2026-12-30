<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — SIM-Dagang Kemenlu RI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: {
                            800: '#163A5C',
                            900: '#0F2942',
                            950: '#091A2B',
                        },
                        gold: {
                            400: '#D4B36A',
                            500: '#C8A24E',
                            600: '#A98636',
                        }
                    }
                }
            }
        }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
    @stack('styles')
</head>
<body class="h-full text-slate-800" x-data="{ sidebarOpen: false }">
<div class="min-h-full flex">
    <!-- Mobile backdrop -->
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-navy-950/60 lg:hidden"></div>

    <!-- Sidebar -->
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-40 w-64 bg-navy-900 text-slate-100 flex flex-col transition-transform duration-200 lg:translate-x-0 lg:static lg:inset-0">
        <!-- Brand -->
        <div class="px-5 py-5 border-b border-white/10 flex items-center gap-3">
            <div class="w-10 h-10 rounded-lg bg-gold-500/20 border border-gold-500/50 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6 text-gold-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                </svg>
            </div>
            <div>
                <div class="text-sm font-bold tracking-wide text-white">SIM-DAGANG</div>
                <div class="text-[11px] text-gold-400 font-medium">Kemenlu RI · 2027</div>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto text-sm">
            @php
                $user = auth()->user();
                $navClass = fn (string $route) => request()->routeIs($route)
                    ? 'bg-gold-500/20 text-gold-400 border border-gold-500/30 font-semibold'
                    : 'text-slate-300 hover:bg-white/5 hover:text-white';
            @endphp

            <div class="px-3 pt-1 pb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Utama</div>
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('dashboard') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z"/></svg>
                Dashboard Eksekutif
            </a>
            <a href="{{ route('trade-data.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('trade-data.index') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 01-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0112 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25"/></svg>
                Data Perdagangan
            </a>

            @if($user->isOperator())
            <div class="px-3 pt-4 pb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Operator</div>
            <a href="{{ route('trade-data.create') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('trade-data.create') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Tambah Data Manual
            </a>
            <a href="{{ route('upload.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('upload.*') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                Upload CSV / Excel
            </a>
            @endif

            @if($user->isVerifikator())
            <div class="px-3 pt-4 pb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Verifikasi</div>
            <a href="{{ route('verification.index') }}" class="flex items-center justify-between px-3 py-2 rounded-lg transition {{ $navClass('verification.*') }}">
                <span class="flex items-center gap-2.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Antrean Verifikasi
                </span>
                @php $pendingNavCount = \App\Models\TradeRecordVersion::where('status', 'pending_verification')->count(); @endphp
                @if($pendingNavCount > 0)
                    <span class="px-2 py-0.5 text-[11px] font-bold rounded-full bg-amber-400 text-navy-950">{{ $pendingNavCount }}</span>
                @endif
            </a>
            @endif

            @if($user->isOperator() || $user->isVerifikator())
            <a href="{{ route('audit-logs.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('audit-logs.*') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Audit Log Aktivitas
            </a>
            @endif

            <div class="px-3 pt-4 pb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Teknis & AI</div>
            <a href="{{ route('sql-explorer.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('sql-explorer.*') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375"/></svg>
                SQL Explorer (5 Query)
            </a>
            <a href="{{ route('simulations.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('simulations.*') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082"/></svg>
                Simulasi Problem Solving
            </a>
            <a href="{{ route('ai-assistant.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('ai-assistant.*') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                AI Asisten Data
            </a>
            <a href="{{ route('api-docs.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition {{ $navClass('api-docs.*') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5"/></svg>
                Dokumentasi REST API
            </a>
        </nav>

        <!-- User Footer -->
        <div class="p-4 border-t border-white/10">
            <div class="text-xs font-semibold text-white truncate">{{ $user->name }}</div>
            <div class="text-[11px] text-slate-400 truncate mb-2">{{ $user->email }}</div>
            <div class="flex items-center justify-between gap-2">
                @php
                    $roleBadge = match($user->role) {
                        'operator' => 'bg-sky-500/20 text-sky-300 border-sky-400/30',
                        'verifikator' => 'bg-emerald-500/20 text-emerald-300 border-emerald-400/30',
                        default => 'bg-amber-500/20 text-amber-300 border-amber-400/30',
                    };
                @endphp
                <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded border {{ $roleBadge }}">{{ $user->roleLabel() }}</span>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="text-xs text-rose-300 hover:text-rose-200 font-medium">Keluar</button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Topbar -->
        <header class="bg-white border-b border-slate-200 px-4 sm:px-6 py-3.5 flex items-center justify-between sticky top-0 z-20">
            <div class="flex items-center gap-3">
                <button @click="sidebarOpen = !sidebarOpen" class="lg:hidden p-1.5 rounded-md text-slate-600 hover:bg-slate-100">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
                </button>
                <div>
                    <h1 class="text-lg font-bold text-navy-900 leading-tight">@yield('page_title', 'Dashboard')</h1>
                    <p class="text-xs text-slate-500 hidden sm:block">@yield('page_subtitle', 'Sistem Informasi Manajemen Data Perdagangan Internasional')</p>
                </div>
            </div>
            <div class="flex items-center gap-3 text-xs">
                <span class="hidden md:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 font-medium">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    Cache v{{ \App\Services\DashboardService::getCacheVersion() }}
                </span>
                <span class="px-2.5 py-1 rounded-full font-semibold bg-navy-900 text-gold-400">
                    {{ $user->roleLabel() }}
                </span>
            </div>
        </header>

        <!-- Flash Messages -->
        <main class="flex-1 p-4 sm:p-6 max-w-[1440px] w-full mx-auto">
            @if(session('success'))
                <div class="mb-4 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-start gap-2.5">
                    <svg class="w-5 h-5 shrink-0 text-emerald-600 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="mb-4 px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
                    <div class="font-semibold mb-1">Terjadi kesalahan validasi:</div>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="border-t border-slate-200 bg-white px-6 py-3 text-xs text-slate-400 flex flex-wrap items-center justify-between gap-2">
            <span>SIM-Dagang Kemenlu RI · Prototipe Technical Test Fullstack Developer 2027</span>
            <span>Laravel 12 · MySQL · Sanctum RBAC · Chart.js</span>
        </footer>
    </div>
</div>
@stack('scripts')
</body>
</html>
