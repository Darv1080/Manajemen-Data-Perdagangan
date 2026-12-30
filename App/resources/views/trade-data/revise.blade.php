@extends('layouts.app')

@section('title', 'Ajukan Revisi')
@section('page_title', 'Ajukan Revisi Nilai Perdagangan')
@section('page_subtitle', 'Dilindungi Optimistic Locking — data terpublikasi tidak berubah sampai revisi disetujui Verifikator')

@section('content')
<div class="max-w-2xl bg-white rounded-xl border border-slate-200 shadow-sm p-6">
    <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 mb-5 grid grid-cols-2 gap-3 text-sm">
        <div>
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Pasangan Negara</div>
            <div class="font-bold text-navy-900">{{ $tradeRecord->reporter->name }} → {{ $tradeRecord->partner->name }}</div>
        </div>
        <div>
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Kode HS</div>
            <div class="font-mono font-bold text-navy-900">HS {{ $tradeRecord->product->hs_code }}</div>
        </div>
        <div>
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Tahun / Jenis</div>
            <div class="font-semibold">{{ $tradeRecord->year }} · {{ ucfirst($tradeRecord->trade_type) }}</div>
        </div>
        <div>
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Sumber Data</div>
            <div class="font-semibold">{{ $tradeRecord->dataSource->name }}</div>
        </div>
        <div>
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Nilai Terpublikasi Saat Ini</div>
            <div class="font-mono font-bold text-emerald-700">
                @if($tradeRecord->currentVersion)
                    USD {{ number_format((float) $tradeRecord->currentVersion->value_usd, 2, ',', '.') }} (v{{ $tradeRecord->currentVersion->version_number }})
                @else
                    Belum terbit
                @endif
            </div>
        </div>
        <div>
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Lock Version (Concurrency Guard)</div>
            <div class="font-mono font-bold text-navy-900">#{{ $tradeRecord->lock_version }}</div>
        </div>
    </div>

    <form method="POST" action="{{ route('trade-data.revise.submit', $tradeRecord->id) }}" class="space-y-4">
        @csrf
        <input type="hidden" name="expected_lock_version" value="{{ old('expected_lock_version', $tradeRecord->lock_version) }}">

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Nilai Revisi Baru (USD) *</label>
            <input type="number" step="0.01" min="0" name="value_usd" value="{{ old('value_usd') }}" required placeholder="Contoh: 880000"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono focus:border-navy-900 outline-none">
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Alasan / Catatan Revisi *</label>
            <textarea name="change_notes" rows="3" required placeholder="Jelaskan sumber koreksi data (mis. rilis resmi Trade Map revisi Q4)..."
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">{{ old('change_notes') }}</textarea>
        </div>

        <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs text-amber-800">
            <strong>Jaminan Integritas:</strong> Pengajuan ini akan dibuat sebagai <strong>versi baru berstatus Pending Verification</strong>. Nilai terpublikasi yang tampil pada dashboard & REST API tetap menggunakan versi lama sampai Verifikator menyetujui.
        </div>

        <div class="flex items-center justify-between pt-2">
            <a href="{{ route('trade-data.history', $tradeRecord->id) }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">← Batal</a>
            <button type="submit" class="px-5 py-2 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold">Ajukan Usulan Revisi</button>
        </div>
    </form>
</div>
@endsection
