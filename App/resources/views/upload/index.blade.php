@extends('layouts.app')

@section('title', 'Upload CSV / Excel')
@section('page_title', 'Unggah Massal CSV / Excel')
@section('page_subtitle', 'Validasi struktur, deteksi duplikasi baris & hash file SHA-256 sebelum penyimpanan')

@section('content')
<!-- Upload Form -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 mb-6">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <div>
            <h2 class="text-sm font-bold text-navy-900">1. Pilih File CSV, XLS, atau XLSX</h2>
            <p class="text-xs text-slate-500 mt-0.5">Mendukung format tabel standar (reporter, partner, hs_code, year, trade_type, value_usd, source) maupun format ekspor Trade Map (<code>Dataset/*.xls</code>).</p>
        </div>
        <a href="{{ route('upload.template') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">
            ↓ Unduh Template CSV
        </a>
    </div>

    <form method="POST" action="{{ route('upload.preview') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <div class="md:col-span-2">
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">File Data *</label>
                <input type="file" name="file" accept=".csv,.txt,.xls,.xlsx" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:bg-navy-900 file:text-white file:text-xs file:font-semibold">
            </div>
            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Mitra (Khusus Trade Map)</label>
                <input type="text" name="partner" placeholder="Otomatis dari nama file" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Sumber (Khusus Trade Map)</label>
                <input type="text" name="source" value="Trade Map" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <button type="submit" class="w-full px-4 py-2 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold transition">Validasi & Preview</button>
            </div>
        </div>
    </form>
</div>

<!-- Preview Result -->
@if(isset($preview))
@php
    $b = $preview['batch'];
    $c = $preview['counts'];
@endphp
<div class="bg-white rounded-xl border {{ $preview['is_duplicate_file'] ? 'border-rose-300 ring-1 ring-rose-200' : 'border-emerald-300' }} shadow-sm p-6 mb-6">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <div>
            <h2 class="text-base font-bold text-navy-900">2. Hasil Validasi File: <span class="font-mono text-sm">{{ $b->filename }}</span></h2>
            <p class="text-xs text-slate-500 mt-0.5">SHA-256: <code class="bg-slate-100 px-1.5 py-0.5 rounded">{{ substr($b->file_hash, 0, 24) }}...</code> · Format: <strong>{{ $b->format }}</strong></p>
        </div>
        @if($preview['is_duplicate_file'])
            <span class="px-3 py-1 rounded-full bg-rose-100 text-rose-800 text-xs font-bold border border-rose-200">
                DUPLICATE FILE DIBLOKIR
            </span>
        @else
            <form method="POST" action="{{ route('upload.commit', $b->id) }}" class="flex items-center gap-3">
                @csrf
                <label class="flex items-center gap-1.5 text-xs text-slate-700">
                    <input type="checkbox" name="include_revisions" value="1" checked class="rounded border-slate-300 text-navy-900">
                    Sertakan usulan revisi
                </label>
                <button type="submit" @disabled(($c['new'] + $c['multi_source'] + $c['revision']) === 0)
                        class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-bold">
                    Commit ke Pending Verification
                </button>
            </form>
        @endif
    </div>

    @if($preview['is_duplicate_file'])
        <div class="mb-4 p-3.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <strong>Proteksi Double Upload Aktif:</strong> File ini memiliki hash SHA-256 yang identik dengan Batch #{{ $preview['existing_batch']->id }} (diunggah pada {{ $preview['existing_batch']->created_at?->format('d M Y H:i') }}). Tombol commit dinonaktifkan agar nilai dashboard tidak berlipat ganda.
        </div>
    @endif

    <div class="grid grid-cols-2 sm:grid-cols-6 gap-2.5 mb-4 text-center text-xs">
        <div class="p-2.5 rounded-lg bg-slate-100"><div class="font-extrabold text-lg text-navy-900">{{ $c['total'] }}</div>Total Baris</div>
        <div class="p-2.5 rounded-lg bg-emerald-50 text-emerald-800"><div class="font-extrabold text-lg">{{ $c['new'] }}</div>Data Baru</div>
        <div class="p-2.5 rounded-lg bg-sky-50 text-sky-800"><div class="font-extrabold text-lg">{{ $c['multi_source'] }}</div>Multi-Sumber</div>
        <div class="p-2.5 rounded-lg bg-amber-50 text-amber-800"><div class="font-extrabold text-lg">{{ $c['revision'] }}</div>Usulan Revisi</div>
        <div class="p-2.5 rounded-lg bg-rose-50 text-rose-800"><div class="font-extrabold text-lg">{{ $c['exact_duplicate'] }}</div>Duplikat</div>
        <div class="p-2.5 rounded-lg bg-red-100 text-red-900"><div class="font-extrabold text-lg">{{ $c['invalid'] }}</div>Invalid</div>
    </div>

    <div class="overflow-x-auto max-h-96 border border-slate-200 rounded-lg">
        <table class="w-full text-xs">
            <thead class="bg-slate-50 text-slate-600 uppercase sticky top-0">
                <tr>
                    <th class="px-3 py-2 text-left">#</th>
                    <th class="px-3 py-2 text-left">Reporter → Mitra</th>
                    <th class="px-3 py-2 text-left">HS</th>
                    <th class="px-3 py-2 text-center">Tahun</th>
                    <th class="px-3 py-2 text-center">Jenis</th>
                    <th class="px-3 py-2 text-right">Nilai USD</th>
                    <th class="px-3 py-2 text-left">Sumber</th>
                    <th class="px-3 py-2 text-center">Klasifikasi</th>
                    <th class="px-3 py-2 text-left">Catatan Validasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($preview['rows'] as $row)
                    @php
                        $clsBadge = match($row['classification']) {
                            'new' => 'bg-emerald-100 text-emerald-800',
                            'multi_source' => 'bg-sky-100 text-sky-800',
                            'revision' => 'bg-amber-100 text-amber-800',
                            'exact_duplicate' => 'bg-rose-100 text-rose-800',
                            default => 'bg-red-200 text-red-900',
                        };
                    @endphp
                    <tr>
                        <td class="px-3 py-2 text-slate-400">{{ $row['source_row_number'] }}</td>
                        <td class="px-3 py-2 font-medium">{{ $row['reporter_name'] }} → {{ $row['partner_name'] }}</td>
                        <td class="px-3 py-2 font-mono">{{ $row['hs_code'] }}</td>
                        <td class="px-3 py-2 text-center">{{ $row['year'] }}</td>
                        <td class="px-3 py-2 text-center">{{ $row['trade_type'] }}</td>
                        <td class="px-3 py-2 text-right font-mono">{{ $row['value_usd'] !== null ? number_format($row['value_usd'], 0, ',', '.') : '-' }}</td>
                        <td class="px-3 py-2">{{ $row['source_name'] }}</td>
                        <td class="px-3 py-2 text-center"><span class="px-2 py-0.5 rounded-full font-bold {{ $clsBadge }}">{{ $row['classification'] }}</span></td>
                        <td class="px-3 py-2 text-slate-500">
                            @if(!empty($row['validation_errors']))
                                {{ implode('; ', $row['validation_errors']) }}
                            @elseif($row['classification'] === 'revision' && isset($row['existing_value_usd']))
                                Nilai lama: USD {{ number_format((float)$row['existing_value_usd'], 0, ',', '.') }}
                            @else
                                OK
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- Upload Batch History -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h3 class="text-sm font-bold text-navy-900">Riwayat Batch Unggahan</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3 text-left">ID / File</th>
                    <th class="px-4 py-3 text-left">Pengunggah</th>
                    <th class="px-4 py-3 text-center">Total</th>
                    <th class="px-4 py-3 text-center">Valid</th>
                    <th class="px-4 py-3 text-center">Duplikat</th>
                    <th class="px-4 py-3 text-center">Revisi</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-left">Waktu</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($batches as $batch)
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-semibold text-navy-900">#{{ $batch->id }} · {{ $batch->filename }}</div>
                        <div class="text-[10px] font-mono text-slate-400">{{ substr($batch->file_hash, 0, 20) }}...</div>
                    </td>
                    <td class="px-4 py-3 text-xs">{{ $batch->uploader?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-center font-semibold">{{ $batch->total_rows }}</td>
                    <td class="px-4 py-3 text-center text-emerald-700 font-semibold">{{ $batch->valid_rows }}</td>
                    <td class="px-4 py-3 text-center text-rose-700 font-semibold">{{ $batch->duplicate_rows }}</td>
                    <td class="px-4 py-3 text-center text-amber-700 font-semibold">{{ $batch->revision_rows }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $batch->status === 'committed' ? 'bg-emerald-100 text-emerald-800' : ($batch->status === 'duplicate_file_blocked' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700') }}">
                            {{ $batch->status }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-xs text-slate-500">{{ $batch->created_at?->format('d M Y H:i') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3 border-t border-slate-100">{{ $batches->links() }}</div>
</div>
@endsection
