@extends('layouts.app')

@section('title', 'Antrean Verifikasi')
@section('page_title', 'Antrean Verifikasi Data')
@section('page_subtitle', 'Persetujuan (satuan atau batch) mempublikasikan versi & menyegarkan cache dashboard; penolakan wajib menyertakan alasan')

@section('content')
@php
    $eligibleIds = [];
    if ($tab === 'pending_verification') {
        $eligibleIds = $versions->getCollection()
            ->filter(fn ($v) => (int) $v->submitted_by !== (int) auth()->id())
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }
@endphp

<!-- Status Tabs -->
<div class="flex flex-wrap gap-2 mb-5">
    @php
        $tabs = [
            'pending_verification' => ['label' => 'Pending Verification', 'color' => 'amber'],
            'approved' => ['label' => 'Approved (Published)', 'color' => 'emerald'],
            'rejected' => ['label' => 'Rejected', 'color' => 'rose'],
            'superseded' => ['label' => 'Superseded', 'color' => 'slate'],
        ];
    @endphp
    @foreach($tabs as $key => $meta)
        <a href="{{ route('verification.index', ['tab' => $key]) }}"
           class="px-4 py-2 rounded-lg text-sm font-semibold border transition flex items-center gap-2 {{ $tab === $key ? 'bg-navy-900 text-white border-navy-900' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
            <span>{{ $meta['label'] }}</span>
            <span class="px-2 py-0.5 rounded-full text-xs {{ $tab === $key ? 'bg-gold-500 text-navy-950 font-bold' : 'bg-slate-100 text-slate-600' }}">{{ $counts[$key] }}</span>
        </a>
    @endforeach
</div>

<div x-data="batchVerifier(@js($eligibleIds))" class="space-y-4">
    <!-- Batch Verification Toolbar (only on Pending Verification tab) -->
    @if($tab === 'pending_verification' && $versions->count() > 0)
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex items-center gap-2 text-sm font-semibold text-navy-900 cursor-pointer select-none">
                        <input type="checkbox" :checked="allSelected" @change="toggleAll()" :disabled="eligibleIds.length === 0"
                               class="w-4 h-4 rounded border-slate-300 text-navy-900 focus:ring-navy-900">
                        <span>Pilih Semua di Halaman Ini</span>
                    </label>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                          :class="selectedIds.length > 0 ? 'bg-navy-900 text-gold-400' : 'bg-slate-100 text-slate-500'">
                        <span x-text="selectedIds.length"></span> data dipilih
                    </span>
                    <button type="button" x-show="selectedIds.length > 0" x-cloak @click="clearSelection()"
                            class="text-xs font-medium text-slate-500 hover:text-slate-800 underline">
                        Batal Pilih
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('verification.bulk-approve') }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <template x-for="id in selectedIds" :key="'approve-' + id">
                            <input type="hidden" name="version_ids[]" :value="id">
                        </template>
                        <input type="text" name="notes" placeholder="Catatan approval batch (opsional)"
                               :disabled="selectedIds.length === 0"
                               class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs w-56 disabled:bg-slate-50 disabled:text-slate-400">
                        <button type="submit" :disabled="selectedIds.length === 0"
                                class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold transition">
                            ✓ Setujui Terpilih (<span x-text="selectedIds.length"></span>)
                        </button>
                    </form>
                    <button type="button" :disabled="selectedIds.length === 0" @click="bulkRejectOpen = !bulkRejectOpen"
                            class="px-4 py-1.5 rounded-lg bg-rose-50 border border-rose-300 hover:bg-rose-100 disabled:opacity-40 disabled:cursor-not-allowed text-rose-700 text-xs font-bold transition">
                        ✕ Tolak Terpilih (<span x-text="selectedIds.length"></span>)
                    </button>
                </div>
            </div>

            <!-- Inline Mandatory Bulk Rejection Reason Panel -->
            <form x-show="bulkRejectOpen && selectedIds.length > 0" x-cloak method="POST" action="{{ route('verification.bulk-reject') }}"
                  class="p-3.5 rounded-lg bg-rose-50 border border-rose-200 space-y-2">
                @csrf
                <template x-for="id in selectedIds" :key="'reject-' + id">
                    <input type="hidden" name="version_ids[]" :value="id">
                </template>
                <label class="block text-xs font-bold text-rose-900">
                    Alasan Penolakan Massal untuk <span x-text="selectedIds.length"></span> Data Terpilih (Wajib Diisi) *
                </label>
                <textarea name="rejection_reason" rows="2" required minlength="5"
                          placeholder="Jelaskan alasan penolakan yang berlaku untuk seluruh data terpilih agar Operator dapat memperbaikinya..."
                          class="w-full rounded-lg border border-rose-300 px-3 py-2 text-xs focus:border-rose-500 outline-none"></textarea>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="bulkRejectOpen = false" class="px-3 py-1.5 rounded-md text-xs text-slate-600 hover:bg-white">Batal</button>
                    <button type="submit" class="px-4 py-1.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
                        Konfirmasi Tolak (<span x-text="selectedIds.length"></span>)
                    </button>
                </div>
            </form>
        </div>
    @endif

    @forelse($versions as $v)
        @php
            $rec = $v->tradeRecord;
            $pub = $rec->currentVersion;
            $isOwn = (int) $v->submitted_by === (int) auth()->id();
        @endphp
        <div class="bg-white rounded-xl border p-5 shadow-sm transition"
             :class="selectedIds.includes('{{ $v->id }}') ? 'border-navy-900 ring-2 ring-navy-900/20' : 'border-slate-200'"
             x-data="{ rejectOpen: false }">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-start gap-3">
                    @if($tab === 'pending_verification')
                        <div class="pt-1">
                            <input type="checkbox" value="{{ $v->id }}" x-model="selectedIds"
                                   @disabled($isOwn)
                                   title="{{ $isOwn ? 'Tidak dapat memilih data yang diajukan sendiri' : 'Pilih untuk verifikasi batch' }}"
                                   class="w-4 h-4 rounded border-slate-300 text-navy-900 focus:ring-navy-900 disabled:opacity-40 disabled:cursor-not-allowed">
                        </div>
                    @endif
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2 py-0.5 rounded bg-navy-900 text-white font-mono text-xs font-bold">v{{ $v->version_number }}</span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $v->statusBadgeClass() }}">{{ $v->statusLabel() }}</span>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[11px] font-semibold uppercase">{{ $v->change_type }}</span>
                            <span class="text-xs font-semibold text-gold-600">{{ $rec->dataSource->name }}</span>
                        </div>
                        <h3 class="text-base font-bold text-navy-900 mt-2">
                            {{ $rec->reporter->name }} → {{ $rec->partner->name }} · HS {{ $rec->product->hs_code }} ({{ $rec->year }} {{ ucfirst($rec->trade_type) }})
                        </h3>
                        <p class="text-xs text-slate-500">{{ $rec->product->name }}</p>

                        <div class="mt-3 flex flex-wrap items-center gap-4 text-sm">
                            @if($pub && $pub->id !== $v->id)
                                <div class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600">
                                    <span class="text-[10px] uppercase font-semibold block">Nilai Lama (Published v{{ $pub->version_number }})</span>
                                    <span class="font-mono font-bold">USD {{ number_format((float) $pub->value_usd, 0, ',', '.') }}</span>
                                </div>
                                <span class="text-slate-400 font-bold">→</span>
                            @endif
                            <div class="px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900">
                                <span class="text-[10px] uppercase font-semibold block">Nilai Diajukan</span>
                                <span class="font-mono font-extrabold text-base">USD {{ number_format((float) $v->value_usd, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="text-right text-xs text-slate-500 space-y-1">
                    <div>Diajukan: <strong class="text-slate-800">{{ $v->submitter?->name }}</strong> ({{ $v->submitted_at?->format('d M Y H:i') }})</div>
                    @if($v->verifier)
                        <div>Diverifikasi: <strong class="text-slate-800">{{ $v->verifier->name }}</strong> ({{ $v->verified_at?->format('d M Y H:i') }})</div>
                    @endif
                    <a href="{{ route('trade-data.history', $rec->id) }}" class="inline-block text-navy-900 hover:underline font-semibold mt-1">Lihat Seluruh Riwayat →</a>
                </div>
            </div>

            @if($v->change_notes)
                <div class="mt-3 text-xs text-slate-600 bg-slate-50 rounded-lg px-3.5 py-2 border border-slate-100">
                    <strong>Catatan Operator:</strong> {{ $v->change_notes }}
                </div>
            @endif

            @if($v->rejection_reason)
                <div class="mt-3 text-xs text-rose-800 bg-rose-50 rounded-lg px-3.5 py-2 border border-rose-200">
                    <strong>Alasan Penolakan:</strong> {{ $v->rejection_reason }}
                </div>
            @endif

            @if($v->status === 'pending_verification')
                <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    @if($isOwn)
                        <span class="text-xs font-semibold text-rose-700">Pemisahan tugas: Anda tidak dapat memverifikasi data yang diajukan sendiri.</span>
                    @else
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('verification.approve', $v->id) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="notes" placeholder="Catatan approval (opsional)" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs w-52">
                                <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                                    ✓ Setujui & Publikasikan
                                </button>
                            </form>
                            <button type="button" @click="rejectOpen = !rejectOpen" class="px-4 py-1.5 rounded-lg bg-rose-50 border border-rose-300 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                ✕ Tolak
                            </button>
                        </div>
                    @endif
                </div>

                <!-- Mandatory Rejection Reason Form -->
                <form x-show="rejectOpen" x-cloak method="POST" action="{{ route('verification.reject', $v->id) }}" class="mt-3 p-3.5 rounded-lg bg-rose-50 border border-rose-200 space-y-2">
                    @csrf
                    <label class="block text-xs font-bold text-rose-900">Alasan Penolakan (Wajib Diisi) *</label>
                    <textarea name="rejection_reason" rows="2" required minlength="5" placeholder="Jelaskan mengapa data ditolak agar Operator dapat memperbaikinya..."
                              class="w-full rounded-lg border border-rose-300 px-3 py-2 text-xs focus:border-rose-500 outline-none"></textarea>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="rejectOpen = false" class="px-3 py-1.5 rounded-md text-xs text-slate-600 hover:bg-white">Batal</button>
                        <button type="submit" class="px-4 py-1.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">Konfirmasi Penolakan</button>
                    </div>
                </form>
            @endif
        </div>
    @empty
        <div class="bg-white rounded-xl border border-slate-200 p-10 text-center text-slate-400">
            Tidak ada data dengan status <strong>{{ $tab }}</strong> saat ini.
        </div>
    @endforelse
</div>

<div class="mt-5">{{ $versions->links() }}</div>
@endsection

@push('scripts')
<script>
function batchVerifier(eligibleIds) {
    return {
        eligibleIds,
        selectedIds: [],
        bulkRejectOpen: false,
        get allSelected() {
            return this.eligibleIds.length > 0 && this.eligibleIds.every(id => this.selectedIds.includes(id));
        },
        toggleAll() {
            if (this.allSelected) {
                this.selectedIds = [];
                this.bulkRejectOpen = false;
            } else {
                this.selectedIds = [...this.eligibleIds];
            }
        },
        clearSelection() {
            this.selectedIds = [];
            this.bulkRejectOpen = false;
        }
    }
}
</script>
@endpush
