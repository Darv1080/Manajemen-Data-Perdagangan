<!DOCTYPE html>
<html lang="id" class="h-full bg-navy-950">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — SIM-Dagang Kemenlu RI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: { 800: '#163A5C', 900: '#0F2942', 950: '#091A2B' },
                        gold: { 400: '#D4B36A', 500: '#C8A24E', 600: '#A98636' }
                    }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="min-h-full bg-gradient-to-br from-navy-950 via-navy-900 to-navy-800 flex items-center justify-center p-4">
<div class="w-full max-w-4xl grid md:grid-cols-5 rounded-2xl overflow-hidden shadow-2xl border border-white/10 bg-white">
    <!-- Left Institutional Panel -->
    <div class="md:col-span-2 bg-navy-900 text-white p-8 flex flex-col justify-between relative overflow-hidden">
        <div class="absolute -right-12 -bottom-12 w-48 h-48 rounded-full bg-gold-500/10 blur-2xl"></div>
        <div class="relative z-10">
            <div class="w-12 h-12 rounded-xl bg-gold-500/20 border border-gold-500/50 flex items-center justify-center mb-5">
                <svg class="w-7 h-7 text-gold-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                </svg>
            </div>
            <h1 class="text-2xl font-extrabold tracking-tight text-white">SIM-DAGANG</h1>
            <p class="text-xs font-semibold uppercase tracking-widest text-gold-400 mt-1">Kementerian Luar Negeri RI</p>
            <p class="text-sm text-slate-300 mt-5 leading-relaxed">
                Prototipe Sistem Informasi Pengelolaan Data Perdagangan Internasional dengan kontrol versi, deteksi duplikasi, rekonsiliasi multi-sumber, verifikasi berjenjang (RBAC), REST API, dan AI Asisten berbasis SQL.
            </p>
        </div>

        <div class="relative z-10 mt-8 pt-6 border-t border-white/10 text-xs text-slate-400 space-y-1">
            <div>✓ Versioning & Audit Trail Append-Only</div>
            <div>✓ Multi-Source Reconciliation (Trade Map / UN Comtrade / BPS)</div>
            <div>✓ Zero-Hallucination AI Verification Guard</div>
        </div>
    </div>

    <!-- Right Login Form -->
    <div class="md:col-span-3 p-8 sm:p-10">
        <h2 class="text-xl font-bold text-navy-900">Masuk ke Sistem</h2>
        <p class="text-sm text-slate-500 mt-1">Gunakan akun demo sesuai peran untuk menguji pembatasan hak akses (RBAC).</p>

        @if($errors->any())
            <div class="mt-4 px-4 py-2.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.post') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', 'operator@kemenlu.go.id') }}" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-navy-900 focus:ring-2 focus:ring-navy-900/20 outline-none">
            </div>
            <div>
                <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Kata Sandi</label>
                <input id="password" name="password" type="password" value="password123" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-navy-900 focus:ring-2 focus:ring-navy-900/20 outline-none">
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="remember" class="rounded border-slate-300 text-navy-900"> Ingat sesi saya
            </label>
            <button type="submit" class="w-full py-2.5 px-4 rounded-lg bg-navy-900 hover:bg-navy-800 text-white font-semibold text-sm transition shadow-sm">
                Masuk
            </button>
        </form>

        <!-- One-click Demo Accounts -->
        <div class="mt-7 pt-5 border-t border-slate-200">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2.5">Isi Cepat Akun Demo (password: <code class="text-navy-900">password123</code>)</div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <button type="button" onclick="fillDemo('operator@kemenlu.go.id')" class="px-3 py-2 rounded-lg border border-sky-200 bg-sky-50 hover:bg-sky-100 text-left transition">
                    <div class="text-xs font-bold text-sky-900">Operator</div>
                    <div class="text-[10px] text-sky-700 truncate">Input & Revisi</div>
                </button>
                <button type="button" onclick="fillDemo('verifikator@kemenlu.go.id')" class="px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-left transition">
                    <div class="text-xs font-bold text-emerald-900">Verifikator</div>
                    <div class="text-[10px] text-emerald-700 truncate">Approve & Reject</div>
                </button>
                <button type="button" onclick="fillDemo('viewer@kemenlu.go.id')" class="px-3 py-2 rounded-lg border border-amber-200 bg-amber-50 hover:bg-amber-100 text-left transition">
                    <div class="text-xs font-bold text-amber-900">Viewer</div>
                    <div class="text-[10px] text-amber-700 truncate">Read-Only Publikasi</div>
                </button>
            </div>
        </div>
    </div>
</div>
<script>
    function fillDemo(email) {
        document.getElementById('email').value = email;
        document.getElementById('password').value = 'password123';
    }
</script>
</body>
</html>
