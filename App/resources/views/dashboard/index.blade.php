@extends('layouts.app')

@section('title', 'Dashboard Eksekutif')
@section('page_title', 'Dashboard Eksekutif Perdagangan')
@section('page_subtitle', 'Visualisasi real-time dari data terverifikasi (1 sumber terpilih, bebas penghitungan ganda)')

@section('content')
@php
    $kpis = $data['kpis'];
    $ver = $data['verification_stats'];
    $fmtUsd = function (float $v) {
        $abs = abs($v);
        $sign = $v < 0 ? '-' : '';
        if ($abs >= 1_000_000_000) return $sign.'$'.number_format($abs / 1_000_000_000, 2, ',', '.').' M';
        if ($abs >= 1_000_000) return $sign.'$'.number_format($abs / 1_000_000, 2, ',', '.').' Jt';
        if ($abs >= 1_000) return $sign.'$'.number_format($abs / 1_000, 1, ',', '.').' Rb';
        return $sign.'$'.number_format($abs, 0, ',', '.');
    };
@endphp

<!-- Filter Bar -->
<form method="GET" action="{{ route('dashboard') }}" class="bg-white rounded-xl border border-slate-200 p-4 mb-5 shadow-sm">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Sumber Agregasi (Tunggal)</label>
            <select name="data_source_id" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2 focus:border-navy-900 outline-none">
                @foreach($sources as $s)
                    <option value="{{ $s->id }}" @selected($data['filters']['data_source_id'] == $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Negara Reporter</label>
            <select name="reporter_country_id" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2 focus:border-navy-900 outline-none">
                @foreach($reporters as $c)
                    <option value="{{ $c->id }}" @selected($data['filters']['reporter_country_id'] == $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Tahun</label>
            <select name="year" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2 focus:border-navy-900 outline-none">
                <option value="">Semua Tahun</option>
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected($data['filters']['year'] == $y)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Produk (Kode HS)</label>
            <select name="product_id" class="w-full rounded-lg border border-slate-300 text-sm px-3 py-2 focus:border-navy-900 outline-none">
                <option value="">Top 5 Produk</option>
                @foreach($products as $p)
                    <option value="{{ $p->id }}" @selected($data['filters']['product_id'] == $p->id)>{{ $p->hs_code }} — {{ \Illuminate\Support\Str::limit($p->name, 28) }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold rounded-lg px-4 py-2 transition">Terapkan</button>
            <a href="{{ route('dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold rounded-lg px-3 py-2 transition">Reset</a>
        </div>
    </div>
    <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
        <span>Menampilkan <strong>hanya data Approved & Published</strong> dari sumber <strong>{{ $data['filters']['source_name'] }}</strong> (mencegah penghitungan ganda antar-sumber).</span>
        <span>Cache Key: <code class="bg-slate-100 px-1.5 py-0.5 rounded text-slate-700">{{ $data['cache_meta']['cache_key'] }}</code> · Dibuat {{ $data['cache_meta']['generated_at'] }}</span>
    </div>
</form>

<!-- A. KPI Cards: Ekspor, Impor, Neraca Perdagangan -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Ekspor</span>
            <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941"/></svg>
            </span>
        </div>
        <div class="text-2xl font-extrabold text-navy-900 mt-2">{{ $fmtUsd($kpis['total_export']) }}</div>
        <div class="text-xs text-slate-500 mt-1">USD {{ number_format($kpis['total_export'], 0, ',', '.') }}</div>
        @if($kpis['yoy_export_growth_pct'] !== null)
            <div class="mt-2 inline-flex items-center text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $kpis['yoy_export_growth_pct'] >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                {{ $kpis['yoy_export_growth_pct'] >= 0 ? '+' : '' }}{{ $kpis['yoy_export_growth_pct'] }}% YoY ({{ $kpis['yoy_period'] }})
            </div>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Impor</span>
            <span class="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6L9 12.75l4.286-4.286a11.948 11.948 0 014.306 6.43l.776 2.898m0 0l3.182-5.511m-3.182 5.51l-5.511-3.181"/></svg>
            </span>
        </div>
        <div class="text-2xl font-extrabold text-navy-900 mt-2">{{ $fmtUsd($kpis['total_import']) }}</div>
        <div class="text-xs text-slate-500 mt-1">USD {{ number_format($kpis['total_import'], 0, ',', '.') }}</div>
        <div class="mt-2 text-[11px] text-slate-400">Sumber: {{ $data['filters']['source_name'] }}</div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Neraca Perdagangan</span>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $kpis['balance_status'] === 'Surplus' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                {{ $kpis['balance_status'] }}
            </span>
        </div>
        <div class="text-2xl font-extrabold mt-2 {{ $kpis['trade_balance'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $fmtUsd($kpis['trade_balance']) }}</div>
        <div class="text-xs text-slate-500 mt-1">USD {{ number_format($kpis['trade_balance'], 0, ',', '.') }}</div>
        <div class="mt-2 text-[11px] text-slate-400">Ekspor − Impor (Published)</div>
    </div>

    <div class="bg-navy-900 text-white rounded-xl border border-navy-800 p-5 shadow-sm">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-gold-400">Cakupan & Integritas</span>
            <span class="w-8 h-8 rounded-lg bg-gold-500/20 text-gold-400 flex items-center justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
            </span>
        </div>
        <div class="text-2xl font-extrabold text-white mt-2">{{ number_format($kpis['record_count']) }} <span class="text-sm font-normal text-slate-300">rekam</span></div>
        <div class="text-xs text-slate-300 mt-1">{{ $kpis['partner_count'] }} negara mitra · {{ $kpis['product_count'] }} produk HS</div>
        <div class="mt-2 text-[11px] text-gold-400">{{ $ver['duplicates_blocked'] }} duplikat diblokir · {{ $ver['pending_verification'] }} menunggu verifikasi</div>
    </div>
</div>

<!-- Row 1 Charts: Top 5 Partners & Verification Status Breakdown -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
    <!-- B. Top 5 Mitra Perdagangan -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-sm font-bold text-navy-900">B. Lima Negara Mitra Perdagangan Terbesar</h2>
                <p class="text-xs text-slate-500">Perbandingan ekspor & impor dari sumber {{ $data['filters']['source_name'] }}</p>
            </div>
        </div>
        <div class="h-72 relative">
            <canvas id="topPartnersChart"></canvas>
        </div>
    </div>

    <!-- E. Informasi Jumlah Data Berdasarkan Status Verifikasi -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col">
        <div class="mb-4">
            <h2 class="text-sm font-bold text-navy-900">E. Status Verifikasi Data</h2>
            <p class="text-xs text-slate-500">Distribusi seluruh versi di database</p>
        </div>
        <div class="h-48 relative mx-auto w-full max-w-[240px]">
            <canvas id="verificationStatusChart"></canvas>
        </div>
        <div class="mt-4 space-y-1.5 text-xs">
            <div class="flex items-center justify-between"><span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>Approved (Published)</span><strong class="text-navy-900">{{ $ver['approved'] }}</strong></div>
            <div class="flex items-center justify-between"><span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>Pending Verification</span><strong class="text-navy-900">{{ $ver['pending_verification'] }}</strong></div>
            <div class="flex items-center justify-between"><span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>Rejected</span><strong class="text-navy-900">{{ $ver['rejected'] }}</strong></div>
            <div class="flex items-center justify-between"><span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-slate-400"></span>Superseded (Histori)</span><strong class="text-navy-900">{{ $ver['superseded'] }}</strong></div>
            <div class="pt-1.5 border-t border-slate-100 flex items-center justify-between text-slate-500"><span>Duplikat Diblokir (Staging)</span><strong>{{ $ver['duplicates_blocked'] }}</strong></div>
        </div>
    </div>
</div>

<!-- Row 2 Charts: Product/Year Trend & Multi-Source Comparison -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <!-- C. Tren Perdagangan Berdasarkan Produk dan Tahun -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-sm font-bold text-navy-900">C. Tren Perdagangan Berdasarkan Produk & Tahun</h2>
            <p class="text-xs text-slate-500">Total nilai perdagangan (USD) per kode HS dari tahun ke tahun</p>
        </div>
        <div class="h-72 relative">
            <canvas id="productTrendChart"></canvas>
        </div>
    </div>

    <!-- D. Perbandingan Nilai Perdagangan dari Sumber Data Berbeda -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-sm font-bold text-navy-900">D. Perbandingan Nilai Antar-Sumber Data</h2>
            <p class="text-xs text-slate-500">Trade Map vs UN Comtrade vs BPS Indonesia (entitas yang tersedia di ≥2 sumber)</p>
        </div>
        <div class="h-72 relative">
            <canvas id="sourceComparisonChart"></canvas>
        </div>
    </div>
</div>

<!-- Multi-source Detail Table -->
@if(count($data['source_comparisons']['rows']) > 0)
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <div>
            <h3 class="text-sm font-bold text-navy-900">Tabel Rekonsiliasi Perbedaan Nilai Antar-Sumber</h3>
            <p class="text-xs text-slate-500">Membantu analis mengidentifikasi selisih laporan antar lembaga statistik internasional</p>
        </div>
        <a href="{{ route('sql-explorer.index', ['query_id' => 2]) }}" class="text-xs font-semibold text-navy-900 hover:text-gold-600">Lihat Query SQL #2 →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-600 text-xs uppercase tracking-wider">
                <tr>
                    <th class="px-4 py-3 text-left">Entitas (Mitra · HS · Tahun)</th>
                    @foreach($data['source_comparisons']['source_names'] as $sn)
                        <th class="px-4 py-3 text-right">{{ $sn }} (USD)</th>
                    @endforeach
                    <th class="px-4 py-3 text-right">Selisih (USD)</th>
                    <th class="px-4 py-3 text-right">% Beda</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($data['source_comparisons']['rows'] as $row)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-medium text-navy-900">{{ $row['label'] }}</td>
                    @foreach($data['source_comparisons']['source_names'] as $sn)
                        <td class="px-4 py-3 text-right font-mono text-xs">
                            @if(isset($row['sources'][$sn]))
                                {{ number_format($row['sources'][$sn], 0, ',', '.') }}
                            @else
                                <span class="text-slate-300">—</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="px-4 py-3 text-right font-mono text-xs text-amber-700 font-semibold">{{ number_format($row['diff'], 0, ',', '.') }}</td>
                    <td class="px-4 py-3 text-right">
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $row['diff_pct'] > 2 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700' }}">{{ $row['diff_pct'] }}%</span>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
const dashData = @json($data);

const usdShort = (v) => {
    const abs = Math.abs(v);
    if (abs >= 1e9) return '$' + (v / 1e9).toFixed(2) + 'B';
    if (abs >= 1e6) return '$' + (v / 1e6).toFixed(2) + 'M';
    if (abs >= 1e3) return '$' + (v / 1e3).toFixed(1) + 'K';
    return '$' + v;
};

// Chart B: Top 5 Partners
new Chart(document.getElementById('topPartnersChart'), {
    type: 'bar',
    data: {
        labels: dashData.top_partners.map(p => p.partner),
        datasets: [
            {
                label: 'Ekspor (USD)',
                data: dashData.top_partners.map(p => p.export),
                backgroundColor: '#0F2942',
                borderRadius: 6,
            },
            {
                label: 'Impor (USD)',
                data: dashData.top_partners.map(p => p.import),
                backgroundColor: '#C8A24E',
                borderRadius: 6,
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: USD ${Number(ctx.raw).toLocaleString('id-ID')}` } }
        },
        scales: { y: { ticks: { callback: v => usdShort(v) } } }
    }
});

// Chart E: Verification Status
const vs = dashData.verification_stats;
new Chart(document.getElementById('verificationStatusChart'), {
    type: 'doughnut',
    data: {
        labels: ['Approved', 'Pending', 'Rejected', 'Superseded'],
        datasets: [{
            data: [vs.approved, vs.pending_verification, vs.rejected, vs.superseded],
            backgroundColor: ['#10b981', '#fbbf24', '#f43f5e', '#94a3b8'],
            borderWidth: 2,
            borderColor: '#ffffff',
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '64%',
        plugins: { legend: { display: false } }
    }
});

// Chart C: Product & Year Trend
const palette = ['#0F2942', '#C8A24E', '#0ea5e9', '#10b981', '#f43f5e'];
new Chart(document.getElementById('productTrendChart'), {
    type: 'line',
    data: {
        labels: dashData.product_trends.years,
        datasets: dashData.product_trends.series.map((s, idx) => ({
            label: s.label,
            data: s.data,
            borderColor: palette[idx % palette.length],
            backgroundColor: palette[idx % palette.length] + '22',
            tension: 0.3,
            borderWidth: 2.5,
            pointRadius: 4,
            fill: false,
        }))
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
            tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: USD ${Number(ctx.raw).toLocaleString('id-ID')}` } }
        },
        scales: { y: { ticks: { callback: v => usdShort(v) } } }
    }
});

// Chart D: Multi-Source Comparison
const scRows = dashData.source_comparisons.rows.slice(0, 6);
const scNames = dashData.source_comparisons.source_names;
const srcColors = ['#0F2942', '#0284c7', '#C8A24E', '#10b981'];
new Chart(document.getElementById('sourceComparisonChart'), {
    type: 'bar',
    data: {
        labels: scRows.map(r => `${r.partner}\nHS ${r.hs_code} (${r.year})`),
        datasets: scNames.map((name, idx) => ({
            label: name,
            data: scRows.map(r => r.sources[name] ?? 0),
            backgroundColor: srcColors[idx % srcColors.length],
            borderRadius: 4,
        }))
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
            tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: USD ${Number(ctx.raw).toLocaleString('id-ID')}` } }
        },
        scales: { y: { ticks: { callback: v => usdShort(v) } } }
    }
});
</script>
@endpush
