@extends('layouts.app')

@section('title', 'Data Perdagangan')
@section('page_title', 'Manajemen Data Perdagangan')
@section('page_subtitle', $isViewer ? 'Menampilkan hanya data yang telah diverifikasi & dipublikasikan (Read-Only)' : 'Pencarian, filter multi-kriteria, sorting, pagination, dan penelusuran riwayat versi')

@section('content')
<div class="bg-white rounded-xl border border-slate-200 p-4 mb-5 shadow-sm">
    <form method="GET" action="{{ route('trade-data.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Pencarian Cepat</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Negara mitra, kode HS, atau nama produk..."
                   class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2 focus:border-navy-900 outline-none">
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Mitra</label>
            <select name="partner" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2">
                <option value="">Semua Mitra</option>
                @foreach($countries as $c)
                    @if($c->name !== 'Indonesia')
                        <option value="{{ $c->name }}" @selected(request('partner') === $c->name)>{{ $c->name }}</option>
                    @endif
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Tahun</label>
            <select name="year" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2">
                <option value="">Semua</option>
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected(request('year') == $y)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Sumber Data</label>
            <select name="source" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2">
                <option value="">Semua Sumber</option>
                @foreach($sources as $s)
                    <option value="{{ $s->name }}" @selected(request('source') === $s->name)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Arus</label>
            <select name="trade_type" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2">
                <option value="">Export & Import</option>
                <option value="export" @selected(request('trade_type') === 'export')>Export</option>
                <option value="import" @selected(request('trade_type') === 'import')>Import</option>
            </select>
        </div>

        @if(!$isViewer)
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Status Versi</label>
            <select name="status" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2">
                <option value="">Semua Status</option>
                <option value="published" @selected(request('status') === 'published')>Published (Approved)</option>
                <option value="pending_verification" @selected(request('status') === 'pending_verification')>Pending Verification</option>
                <option value="rejected" @selected(request('status') === 'rejected')>Rejected</option>
            </select>
        </div>
        @endif

        <div class="flex gap-2 {{ $isViewer ? 'lg:col-span-2' : 'lg:col-span-1' }}">
            <button type="submit" class="flex-1 bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold rounded-lg px-4 py-2 transition">Filter</button>
            <a href="{{ route('trade-data.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold rounded-lg px-3 py-2 transition">Reset</a>
        </div>

        @if(auth()->user()->isOperator())
        <div class="flex gap-2 lg:col-span-4 justify-end">
            <a href="{{ route('upload.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-navy-900 text-navy-900 hover:bg-navy-900/5 text-sm font-semibold transition">Upload CSV/Excel</a>
            <a href="{{ route('trade-data.create') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-gold-500 hover:bg-gold-600 text-navy-950 text-sm font-bold transition">+ Tambah Data</a>
        </div>
        @endif
    </form>
</div>

<!-- Data Table -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        @php
            $sortLink = function (string $col, string $label) use ($sortBy, $sortDir) {
                $nextDir = ($sortBy === $col && $sortDir === 'asc') ? 'desc' : 'asc';
                $arrow = $sortBy === $col ? ($sortDir === 'asc' ? ' ↑' : ' ↓') : '';
                $url = request()->fullUrlWithQuery(['sort_by' => $col, 'sort_dir' => $nextDir]);
                return '<a href="'.e($url).'" class="hover:text-navy-900 whitespace-nowrap">'.e($label).$arrow.'</a>';
            };
        @endphp
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 text-xs uppercase tracking-wider">
                <tr>
                    <th class="px-4 py-3 text-left">Reporter → {!! $sortLink('partner', 'Mitra') !!}</th>
                    <th class="px-4 py-3 text-left">{!! $sortLink('hs_code', 'Kode HS & Produk') !!}</th>
                    <th class="px-4 py-3 text-center">{!! $sortLink('year', 'Tahun') !!}</th>
                    <th class="px-4 py-3 text-center">Jenis</th>
                    <th class="px-4 py-3 text-right">{!! $sortLink('value_usd', 'Nilai Published (USD)') !!}</th>
                    <th class="px-4 py-3 text-left">{!! $sortLink('source', 'Sumber') !!}</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($records as $rec)
                    @php
                        $pub = $rec->currentVersion;
                        $latest = $rec->latestVersion;
                        $pending = $rec->pendingVersion;
                    @endphp
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-navy-900">{{ $rec->partner->name }}</div>
                            <div class="text-[11px] text-slate-400">dari {{ $rec->reporter->name }}</div>
                        </td>
                        <td class="px-4 py-3 max-w-xs">
                            <div class="font-mono text-xs font-bold text-navy-900">HS {{ $rec->product->hs_code }}</div>
                            <div class="text-xs text-slate-500 truncate" title="{{ $rec->product->name }}">{{ $rec->product->name }}</div>
                        </td>
                        <td class="px-4 py-3 text-center font-semibold">{{ $rec->year }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $rec->trade_type === 'export' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700' }}">
                                {{ ucfirst($rec->trade_type) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right font-mono">
                            @if($pub)
                                <div class="font-bold text-navy-900">{{ number_format((float) $pub->value_usd, 0, ',', '.') }}</div>
                                <div class="text-[10px] text-slate-400">v{{ $pub->version_number }} published</div>
                            @else
                                <span class="text-slate-400 text-xs italic">Belum terbit</span>
                                @if(!$isViewer && $latest)
                                    <div class="text-[11px] text-amber-700 font-semibold">Usulan: {{ number_format((float) $latest->value_usd, 0, ',', '.') }}</div>
                                @endif
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs font-medium text-slate-700">{{ $rec->dataSource->name }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($pub)
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold border bg-emerald-100 text-emerald-800 border-emerald-200">Published</span>
                            @elseif($latest)
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $latest->statusBadgeClass() }}">{{ $latest->statusLabel() }}</span>
                            @endif
                            @if(!$isViewer && $pending && $pub)
                                <div class="mt-1">
                                    <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800 border border-amber-200">Revisi v{{ $pending->version_number }} pending</span>
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                            <a href="{{ route('trade-data.history', $rec->id) }}" class="inline-flex px-2.5 py-1 rounded-md border border-slate-200 hover:bg-slate-100 text-xs font-medium text-slate-700">Riwayat</a>
                            @if(auth()->user()->isOperator())
                                <a href="{{ route('trade-data.revise', $rec->id) }}" class="inline-flex px-2.5 py-1 rounded-md bg-navy-900 hover:bg-navy-800 text-xs font-semibold text-white">Revisi</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-10 text-center text-slate-400">Tidak ada data perdagangan sesuai filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3 border-t border-slate-200 bg-slate-50/50">
        {{ $records->links() }}
    </div>
</div>
@endsection
