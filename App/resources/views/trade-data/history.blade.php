@extends('layouts.app')

@section('title', 'Riwayat Versi')
@section('page_title', 'Riwayat Perubahan Nilai (Audit Trail)')
@section('page_subtitle', 'Seluruh versi tersimpan secara append-only tanpa menghapus data historis')

@section('content')
<div class="bg-white rounded-xl border border-slate-200 p-5 mb-5 shadow-sm flex flex-wrap items-center justify-between gap-4">
    <div>
        <div class="text-xs font-semibold uppercase tracking-wider text-gold-600">{{ $tradeRecord->dataSource->name }}</div>
        <h2 class="text-lg font-extrabold text-navy-900">{{ $tradeRecord->reporter->name }} → {{ $tradeRecord->partner->name }} · HS {{ $tradeRecord->product->hs_code }} ({{ $tradeRecord->year }} {{ ucfirst($tradeRecord->trade_type) }})</h2>
        <p class="text-xs text-slate-500 mt-0.5">{{ $tradeRecord->product->name }}</p>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('trade-data.index') }}" class="px-3.5 py-2 rounded-lg border border-slate-200 text-sm font-medium text-slate-700 hover:bg-slate-50">← Daftar</a>
        @if(auth()->user()->isOperator())
            <a href="{{ route('trade-data.revise', $tradeRecord->id) }}" class="px-4 py-2 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold">+ Ajukan Revisi</a>
        @endif
    </div>
</div>

<div class="space-y-4">
    @foreach($tradeRecord->versions as $version)
    <div class="bg-white rounded-xl border {{ $version->is_published ? 'border-emerald-300 ring-1 ring-emerald-200' : 'border-slate-200' }} p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2.5 py-0.5 rounded-md bg-navy-900 text-white font-mono text-xs font-bold">v{{ $version->version_number }}</span>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $version->statusBadgeClass() }}">{{ $version->statusLabel() }}</span>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[11px] font-medium uppercase">{{ $version->change_type }}</span>
                    @if($version->is_published)
                        <span class="px-2 py-0.5 rounded bg-emerald-600 text-white text-[11px] font-bold">AKTIF DI DASHBOARD</span>
                    @endif
                </div>
                <div class="text-2xl font-extrabold font-mono text-navy-900 mt-2">USD {{ number_format((float) $version->value_usd, 2, ',', '.') }}</div>
            </div>
            <div class="text-right text-xs text-slate-500 space-y-0.5">
                <div>Diajukan oleh: <strong class="text-slate-700">{{ $version->submitter?->name ?? '-' }}</strong></div>
                <div>{{ $version->submitted_at?->format('d M Y H:i') }}</div>
                @if($version->verifier)
                    <div class="pt-1">Diverifikasi: <strong class="text-slate-700">{{ $version->verifier->name }}</strong> ({{ $version->verified_at?->format('d M Y H:i') }})</div>
                @endif
            </div>
        </div>

        @if($version->change_notes)
            <div class="mt-3 text-sm text-slate-600 bg-slate-50 rounded-lg px-3.5 py-2 border border-slate-100">
                <strong>Catatan:</strong> {{ $version->change_notes }}
            </div>
        @endif

        @if($version->rejection_reason)
            <div class="mt-3 text-sm text-rose-800 bg-rose-50 rounded-lg px-3.5 py-2 border border-rose-200">
                <strong>Alasan Penolakan:</strong> {{ $version->rejection_reason }}
            </div>
        @endif

        @if(auth()->user()->isOperator() && $version->status === 'rejected')
            <form method="POST" action="{{ route('trade-data.versions.resubmit', $version->id) }}" class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap gap-2 items-end">
                @csrf
                <div>
                    <label class="block text-[10px] font-semibold uppercase text-slate-500 mb-1">Nilai Perbaikan (USD)</label>
                    <input type="number" step="0.01" min="0" name="value_usd" value="{{ (float) $version->value_usd }}" required class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-mono w-44">
                </div>
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-[10px] font-semibold uppercase text-slate-500 mb-1">Catatan Perbaikan</label>
                    <input type="text" name="change_notes" placeholder="Perbaikan sesuai catatan verifikator" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                </div>
                <button type="submit" class="px-4 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-navy-950 font-bold text-sm">Ajukan Ulang</button>
            </form>
        @endif
    </div>
    @endforeach
</div>
@endsection
