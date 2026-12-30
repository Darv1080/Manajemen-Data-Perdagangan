<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Akses Ditolak — SIM-Dagang Kemenlu RI</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="h-full flex items-center justify-center p-6">
    <div class="max-w-md w-full bg-white rounded-2xl border border-slate-200 shadow-lg p-8 text-center">
        <div class="w-14 h-14 rounded-2xl bg-rose-100 text-rose-600 mx-auto flex items-center justify-center text-2xl font-extrabold mb-4">403</div>
        <h1 class="text-xl font-bold text-slate-900">Akses Ditolak</h1>
        <p class="text-sm text-slate-600 mt-2">{{ $exception->getMessage() ?: 'Anda tidak memiliki hak akses untuk membuka halaman atau menjalankan tindakan ini.' }}</p>
        <p class="text-xs text-slate-400 mt-3">Percobaan akses tidak sah ini telah dicatat ke dalam <code>audit_logs</code>.</p>
        <a href="{{ route('dashboard') }}" class="inline-block mt-6 px-5 py-2.5 rounded-lg bg-[#0F2942] text-white text-sm font-semibold hover:bg-[#163A5C]">← Kembali ke Dashboard</a>
    </div>
</body>
</html>
