@extends('layouts.app')

@section('title', 'SQL Explorer (5 Query)')
@section('page_title', 'SQL Explorer — Simulasi 5 Query Wajib')
@section('page_subtitle', 'Menjalankan query SQL Bagian 1B secara langsung terhadap database aktif')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-4 gap-5">
    <!-- Query Selector -->
    <div class="space-y-2">
        @foreach($catalog as $id => $item)
            <a href="{{ route('sql-explorer.index', ['query_id' => $id]) }}"
               class="block p-3.5 rounded-xl border text-sm transition {{ $selectedId === $id ? 'bg-navy-900 text-white border-navy-900 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                <div class="text-[11px] font-bold uppercase {{ $selectedId === $id ? 'text-gold-400' : 'text-slate-400' }}">Query #{{ $id }}</div>
                <div class="font-semibold mt-0.5 leading-snug">{{ str_replace("Query {$id} — ", '', $item['title']) }}</div>
            </a>
        @endforeach
    </div>

    <!-- Query Detail & Result -->
    <div class="lg:col-span-3 space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                <h2 class="text-base font-bold text-navy-900">{{ $result['title'] }}</h2>
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-semibold">
                    {{ $result['row_count'] }} baris · {{ $result['execution_ms'] }} ms
                </span>
            </div>
            <p class="text-xs text-slate-600 mb-3">{{ $result['description'] }}</p>

            @if(in_array($selectedId, [3, 4], true))
                <form method="GET" action="{{ route('sql-explorer.index') }}" class="mb-3 flex flex-wrap items-center gap-2 text-xs">
                    <input type="hidden" name="query_id" value="{{ $selectedId }}">
                    <label class="font-semibold text-slate-600">Pilih Sumber Tunggal:</label>
                    <select name="data_source_id" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                        @foreach($sources as $s)
                            <option value="{{ $s->id }}" @selected(($result['bindings'][0] ?? null) == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-navy-900 text-white font-semibold">Jalankan Ulang</button>
                </form>
            @elseif($selectedId === 5)
                <form method="GET" action="{{ route('sql-explorer.index') }}" class="mb-3 flex flex-wrap items-center gap-2 text-xs">
                    <input type="hidden" name="query_id" value="5">
                    <input type="text" name="hs_code" value="{{ request('hs_code', '1511') }}" placeholder="HS Code" class="w-24 rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                    <select name="partner" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                        @foreach($partners as $p)
                            <option value="{{ $p->name }}" @selected(request('partner', 'China') === $p->name)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                    <input type="number" name="year" value="{{ request('year', 2024) }}" class="w-24 rounded-lg border border-slate-300 px-2.5 py-1.5">
                    <select name="source" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                        @foreach($sources as $s)
                            <option value="{{ $s->name }}" @selected(request('source', 'Trade Map') === $s->name)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-navy-900 text-white font-semibold">Jalankan Ulang</button>
                </form>
            @endif

            <pre class="bg-navy-950 text-emerald-300 text-xs p-4 rounded-lg overflow-x-auto leading-relaxed">{{ $result['sql'] }}</pre>
            @if(!empty($result['bindings']))
                <div class="mt-2 text-xs text-slate-500">Parameter Bindings: <code class="bg-slate-100 px-1.5 py-0.5 rounded">{{ json_encode($result['bindings']) }}</code></div>
            @endif
            <div class="mt-3 p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-900">
                <strong>Penjelasan Teknis:</strong> {{ $result['explanation'] }}
            </div>
        </div>

        <!-- Result Table -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-600">
                Hasil Eksekusi ({{ $result['row_count'] }} baris)
            </div>
            <div class="overflow-x-auto">
                @if(count($result['rows']) > 0)
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase">
                            <tr>
                                @foreach(array_keys($result['rows'][0]) as $col)
                                    <th class="px-3 py-2.5 text-left whitespace-nowrap">{{ $col }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($result['rows'] as $row)
                                <tr class="hover:bg-slate-50">
                                    @foreach($row as $val)
                                        <td class="px-3 py-2 font-mono whitespace-nowrap">{{ is_null($val) ? 'NULL' : (is_numeric($val) && str_contains((string)$val, '.') ? number_format((float)$val, 2, ',', '.') : $val) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="p-8 text-center text-slate-400 text-sm">Query tidak mengembalikan baris untuk parameter ini.</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
