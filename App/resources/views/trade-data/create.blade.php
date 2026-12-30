@extends('layouts.app')

@section('title', 'Tambah Data Manual')
@section('page_title', 'Tambah Data Perdagangan Manual')
@section('page_subtitle', 'Deteksi otomatis duplikasi, data multi-sumber, dan usulan revisi sebelum penyimpanan')

@section('content')
<div class="max-w-3xl bg-white rounded-xl border border-slate-200 shadow-sm p-6" x-data="duplicateChecker()">
    <form method="POST" action="{{ route('trade-data.store') }}" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Negara Reporter *</label>
                <input type="text" name="reporter" list="countryList" x-model="form.reporter" @input.debounce.400ms="check()" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Negara Mitra (Partner) *</label>
                <input type="text" name="partner" list="countryList" x-model="form.partner" @input.debounce.400ms="check()" required placeholder="mis. China, Japan, Singapore"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">
            </div>
            <datalist id="countryList">
                @foreach($countries as $c)<option value="{{ $c->name }}">@endforeach
            </datalist>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Kode HS *</label>
                <input type="text" name="hs_code" list="productList" x-model="form.hs_code" @input.debounce.400ms="check()" required placeholder="mis. 1511"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono focus:border-navy-900 outline-none">
            </div>
            <datalist id="productList">
                @foreach($products as $p)<option value="{{ $p->hs_code }}">{{ $p->name }}</option>@endforeach
            </datalist>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Nama Produk (opsional jika HS baru)</label>
                <input type="text" name="product_name" value="{{ old('product_name') }}" placeholder="Deskripsi komoditas"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Tahun *</label>
                <input type="number" name="year" x-model="form.year" @input.debounce.400ms="check()" min="1990" max="2100" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Jenis Perdagangan *</label>
                <select name="trade_type" x-model="form.trade_type" @change="check()" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">
                    <option value="export">Export (Ekspor)</option>
                    <option value="import">Import (Impor)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Sumber Data *</label>
                <input type="text" name="source" list="sourceList" x-model="form.source" @input.debounce.400ms="check()" required placeholder="Trade Map / UN Comtrade / BPS Indonesia"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">
                <datalist id="sourceList">
                    @foreach($sources as $s)<option value="{{ $s->name }}">@endforeach
                </datalist>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Nilai Perdagangan (USD) *</label>
                <input type="number" step="0.01" min="0" name="value_usd" x-model="form.value_usd" @input.debounce.400ms="check()" required placeholder="850000"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono focus:border-navy-900 outline-none">
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Catatan Pengajuan / Referensi Dokumen</label>
            <textarea name="change_notes" rows="2" placeholder="Mis. rilis laporan kuartalan Trade Map..."
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-navy-900 outline-none">{{ old('change_notes') }}</textarea>
        </div>

        <!-- Live Duplicate/Multi-source/Revision Check Banner -->
        <div x-show="status" x-cloak class="rounded-lg p-3.5 text-sm border" :class="bannerClass">
            <div class="font-bold flex items-center gap-2">
                <span x-text="badgeTitle"></span>
            </div>
            <p class="mt-0.5 text-xs" x-text="message"></p>
        </div>

        <div class="flex items-center justify-between pt-3 border-t border-slate-100">
            <a href="{{ route('trade-data.index') }}" class="text-sm font-medium text-slate-600 hover:text-slate-800">← Kembali</a>
            <div class="flex gap-2">
                <button type="button" @click="check()" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 text-sm font-semibold">Cek Duplikasi</button>
                <button type="submit" :disabled="status === 'exact_duplicate'" :class="status === 'exact_duplicate' ? 'opacity-50 cursor-not-allowed' : ''"
                        class="px-5 py-2 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold transition">
                    Ajukan untuk Verifikasi
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function duplicateChecker() {
    return {
        form: {
            reporter: @json(old('reporter', 'Indonesia')),
            partner: @json(old('partner', '')),
            hs_code: @json(old('hs_code', '')),
            year: @json(old('year', 2024)),
            trade_type: @json(old('trade_type', 'export')),
            source: @json(old('source', 'Trade Map')),
            value_usd: @json(old('value_usd', '')),
        },
        status: null,
        message: '',
        get badgeTitle() {
            const map = {
                new: 'Data Baru — Siap Diajukan',
                multi_source: 'Multi-Sumber (Bukan Duplikat)',
                revision: 'Terdeteksi sebagai Usulan Revisi',
                exact_duplicate: 'Duplikasi Persis Diblokir',
            };
            return map[this.status] || '';
        },
        get bannerClass() {
            const map = {
                new: 'bg-emerald-50 border-emerald-200 text-emerald-800',
                multi_source: 'bg-sky-50 border-sky-200 text-sky-800',
                revision: 'bg-amber-50 border-amber-200 text-amber-800',
                exact_duplicate: 'bg-rose-50 border-rose-200 text-rose-800',
            };
            return map[this.status] || '';
        },
        async check() {
            if (!this.form.reporter || !this.form.partner || !this.form.hs_code || !this.form.year || !this.form.source) {
                this.status = null;
                return;
            }
            const res = await fetch('{{ route("trade-data.check-duplicate") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(this.form)
            });
            if (res.ok) {
                const data = await res.json();
                this.status = data.classification;
                this.message = data.message;
            }
        }
    }
}
</script>
@endpush
