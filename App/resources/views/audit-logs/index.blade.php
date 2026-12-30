@extends('layouts.app')

@section('title', 'Audit Log Aktivitas')
@section('page_title', 'Audit Log & Riwayat Aktivitas Sistem')
@section('page_subtitle', 'Rekam jejak pengguna, waktu, aksi, alamat IP, dan perubahan nilai (old vs new)')

@section('content')
<div class="bg-white rounded-xl border border-slate-200 p-4 mb-5 shadow-sm">
    <form method="GET" action="{{ route('audit-logs.index') }}" class="flex flex-wrap gap-3 items-end">
        <div class="min-w-[240px]">
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Filter Aktivitas</label>
            <select name="action" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2">
                <option value="">Semua Aktivitas</option>
                @foreach($actionGroups as $act)
                    <option value="{{ $act }}" @selected(request('action') === $act)>{{ $act }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="px-4 py-2 rounded-lg bg-navy-900 text-white text-sm font-semibold">Filter</button>
        <a href="{{ route('audit-logs.index') }}" class="px-3 py-2 rounded-lg bg-slate-100 text-slate-700 text-sm font-semibold">Reset</a>
    </form>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-slate-50 text-slate-600 uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Waktu</th>
                    <th class="px-4 py-3 text-left">Pengguna (Role)</th>
                    <th class="px-4 py-3 text-left">Aktivitas</th>
                    <th class="px-4 py-3 text-left">Nilai Lama</th>
                    <th class="px-4 py-3 text-left">Nilai Baru</th>
                    <th class="px-4 py-3 text-left">IP</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($logs as $log)
                <tr class="hover:bg-slate-50 align-top">
                    <td class="px-4 py-3 whitespace-nowrap text-slate-500">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                    <td class="px-4 py-3">
                        <div class="font-semibold text-navy-900">{{ $log->user?->name ?? 'System' }}</div>
                        <div class="text-[10px] uppercase text-slate-400">{{ $log->user?->role ?? '-' }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded font-mono text-[11px] font-semibold bg-slate-100 text-navy-900">{{ $log->action }}</span>
                    </td>
                    <td class="px-4 py-3 font-mono text-[10px] text-slate-500 max-w-xs break-all">{{ $log->old_values ? json_encode($log->old_values) : '—' }}</td>
                    <td class="px-4 py-3 font-mono text-[10px] text-slate-700 max-w-xs break-all">{{ $log->new_values ? json_encode($log->new_values) : '—' }}</td>
                    <td class="px-4 py-3 font-mono text-slate-400">{{ $log->ip_address ?? '-' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3 border-t border-slate-100">{{ $logs->links() }}</div>
</div>
@endsection
