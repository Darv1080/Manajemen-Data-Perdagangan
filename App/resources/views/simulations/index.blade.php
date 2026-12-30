@extends('layouts.app')

@section('title', 'Simulasi Problem Solving')
@section('page_title', 'Simulasi Evaluasi Sistem (5 Skenario Masalah)')
@section('page_subtitle', 'Bukti langsung pencegahan & penanganan untuk kelima kasus pada Bagian 4A')

@section('content')
@php
    $cases = [
        1 => ['title' => 'Operator Mengunggah File Sama Dua Kali', 'guard' => 'SHA-256 File Hash + Unique Business Key', 'color' => 'sky'],
        2 => ['title' => 'Dua Operator Mengedit Data Bersamaan', 'guard' => 'Optimistic Locking (lock_version → 409 Conflict)', 'color' => 'amber'],
        3 => ['title' => 'Viewer Mencoba Mengubah Data via API', 'guard' => 'Sanctum + Middleware EnsureRole (403 Forbidden)', 'color' => 'rose'],
        4 => ['title' => 'Data 100.000 Baris — Query Lambat', 'guard' => 'Composite Indexes + Server-Side Pagination', 'color' => 'indigo'],
        5 => ['title' => 'Data Disetujui, Dashboard Belum Berubah', 'guard' => 'Versioned Cache Key Atomic Invalidation', 'color' => 'emerald'],
    ];
@endphp

<div class="space-y-4" x-data="simulator()">
    @foreach($cases as $num => $meta)
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded bg-navy-900 text-gold-400 text-xs font-bold">Kasus #{{ $num }}</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-xs font-medium">{{ $meta['guard'] }}</span>
                </div>
                <h3 class="text-base font-bold text-navy-900 mt-1.5">{{ $meta['title'] }}</h3>
            </div>
            <button type="button" @click="runCase({{ $num }})" :disabled="loading[{{ $num }}]"
                    class="px-4 py-2 rounded-lg bg-navy-900 hover:bg-navy-800 disabled:opacity-50 text-white text-xs font-bold transition">
                <span x-show="!loading[{{ $num }}]">▶ Jalankan Simulasi</span>
                <span x-show="loading[{{ $num }}]" x-cloak>Menjalankan...</span>
            </button>
        </div>

        <div x-show="results[{{ $num }}]" x-cloak class="mt-4 pt-4 border-t border-slate-100 space-y-2">
            <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm">
                <strong class="block mb-0.5" x-text="results[{{ $num }}]?.title"></strong>
                <span x-text="results[{{ $num }}]?.summary"></span>
            </div>
            <pre class="bg-navy-950 text-emerald-300 text-xs p-3.5 rounded-lg overflow-x-auto" x-text="JSON.stringify(results[{{ $num }}]?.evidence, null, 2)"></pre>
        </div>
    </div>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
function simulator() {
    return {
        loading: {},
        results: {},
        async runCase(id) {
            this.loading[id] = true;
            try {
                const res = await fetch(`/simulations/run/${id}`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                });
                this.results[id] = await res.json();
            } finally {
                this.loading[id] = false;
            }
        }
    }
}
</script>
@endpush
