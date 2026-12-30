@extends('layouts.app')

@section('title', 'Dokumentasi REST API')
@section('page_title', 'Dokumentasi REST API v1')
@section('page_subtitle', 'Endpoint data terpublikasi, filter, pagination, autentikasi Sanctum, dan RBAC backend')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5" x-data="apiTester()">
    <div class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h2 class="text-sm font-bold text-navy-900 mb-3">Daftar Endpoint Utama</h2>
            <div class="space-y-3 text-xs">
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-emerald-600 text-white font-bold mr-2">GET</span>
                    <code class="font-bold text-navy-900">/api/v1/trade-data</code>
                    <p class="text-slate-600 mt-1">Mengambil data perdagangan <strong>yang telah dipublikasikan</strong>. Filter: <code>reporter</code>, <code>partner</code>, <code>year</code>, <code>hs_code</code>, <code>trade_type</code>, <code>source</code>, <code>search</code>, <code>sort_by</code>, <code>sort_dir</code>, <code>per_page</code>, <code>page</code>.</p>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-emerald-600 text-white font-bold mr-2">GET</span>
                    <code class="font-bold text-navy-900">/api/v1/trade-data/{id}</code>
                    <p class="text-slate-600 mt-1">Detail 1 rekam terpublikasi beserta histori versi approved/superseded.</p>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-emerald-600 text-white font-bold mr-2">GET</span>
                    <code class="font-bold text-navy-900">/api/v1/dashboard/summary</code>
                    <p class="text-slate-600 mt-1">Ringkasan KPI, Top 5 mitra, tren, perbandingan sumber, dan status verifikasi.</p>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-sky-600 text-white font-bold mr-2">POST</span>
                    <code class="font-bold text-navy-900">/api/v1/auth/token</code>
                    <p class="text-slate-600 mt-1">Mendapatkan Sanctum Bearer Token untuk endpoint tulis/verifikasi.</p>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-amber-600 text-white font-bold mr-2">POST / PUT</span>
                    <code class="font-bold text-navy-900">/api/v1/trade-data</code>
                    <p class="text-slate-600 mt-1">Khusus <strong>Operator</strong> (<code>auth:sanctum</code> + <code>role:operator</code>). Viewer otomatis mendapat <code>403 Forbidden</code>.</p>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-purple-600 text-white font-bold mr-2">POST</span>
                    <code class="font-bold text-navy-900">/api/v1/verification/{version}/approve|reject</code>
                    <p class="text-slate-600 mt-1">Khusus <strong>Verifikator</strong> (<code>auth:sanctum</code> + <code>role:verifikator</code>).</p>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <span class="px-2 py-0.5 rounded bg-purple-600 text-white font-bold mr-2">POST</span>
                    <code class="font-bold text-navy-900">/api/v1/verification/bulk-approve|bulk-reject</code>
                    <p class="text-slate-600 mt-1">Batch verifikasi massal khusus <strong>Verifikator</strong> (<code>version_ids[]</code>; penolakan wajib <code>rejection_reason</code>).</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="text-sm font-bold text-navy-900 mb-2">Contoh Penggunaan cURL</h3>
            <pre class="bg-navy-950 text-emerald-300 text-[11px] p-3.5 rounded-lg overflow-x-auto leading-relaxed"># Filter published trade data
curl "{{ url('/api/v1/trade-data?reporter=Indonesia&partner=Japan&year=2024&hs_code=2701&per_page=10') }}"

# Issue Sanctum token (Viewer)
curl -X POST "{{ url('/api/v1/auth/token') }}" \
  -H "Content-Type: application/json" \
  -d '{"email":"viewer@kemenlu.go.id","password":"password123"}'

# Attempt write as Viewer -> returns 403 Forbidden + audit log
curl -X POST "{{ url('/api/v1/trade-data') }}" \
  -H "Authorization: Bearer &lt;TOKEN&gt;" \
  -H "Content-Type: application/json" \
  -d '{"reporter":"Indonesia","partner":"Japan","hs_code":"2701","year":2024,"trade_type":"export","value_usd":999999,"source":"Trade Map"}'</pre>
        </div>
    </div>

    <!-- Live GET Tester -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col">
        <h2 class="text-sm font-bold text-navy-900 mb-3">Uji Langsung Endpoint GET</h2>
        <div class="grid grid-cols-2 gap-2.5 text-xs mb-3">
            <div>
                <label class="font-semibold text-slate-600">Reporter</label>
                <input type="text" x-model="params.reporter" class="w-full mt-1 rounded-lg border border-slate-300 px-2.5 py-1.5">
            </div>
            <div>
                <label class="font-semibold text-slate-600">Partner</label>
                <input type="text" x-model="params.partner" placeholder="Japan / China / ..." class="w-full mt-1 rounded-lg border border-slate-300 px-2.5 py-1.5">
            </div>
            <div>
                <label class="font-semibold text-slate-600">Year</label>
                <input type="text" x-model="params.year" placeholder="2024" class="w-full mt-1 rounded-lg border border-slate-300 px-2.5 py-1.5">
            </div>
            <div>
                <label class="font-semibold text-slate-600">HS Code</label>
                <input type="text" x-model="params.hs_code" placeholder="2701 / 1511" class="w-full mt-1 rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
            </div>
        </div>
        <button type="button" @click="run()" class="w-full py-2 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold mb-3">
            Kirim Request GET
        </button>
        <div class="text-[11px] font-mono text-slate-500 mb-2 truncate" x-text="lastUrl"></div>
        <pre class="flex-1 bg-navy-950 text-emerald-300 text-[11px] p-4 rounded-lg overflow-auto max-h-[460px]" x-text="responseText"></pre>
    </div>
</div>
@endsection

@push('scripts')
<script>
function apiTester() {
    return {
        params: { reporter: 'Indonesia', partner: 'Japan', year: '2024', hs_code: '2701' },
        lastUrl: '',
        responseText: '// Klik "Kirim Request GET" untuk melihat respons JSON langsung dari database...',
        async run() {
            const qs = new URLSearchParams(Object.entries(this.params).filter(([,v]) => v !== ''));
            const url = `/api/v1/trade-data?${qs.toString()}`;
            this.lastUrl = url;
            const res = await fetch(url);
            const json = await res.json();
            this.responseText = JSON.stringify(json, null, 2);
        }
    }
}
</script>
@endpush
