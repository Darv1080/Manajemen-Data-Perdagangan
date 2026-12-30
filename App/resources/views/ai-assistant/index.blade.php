@extends('layouts.app')

@section('title', 'AI Asisten Data')
@section('page_title', 'AI Asisten Data Perdagangan')
@section('page_subtitle', 'Tanya jawab bahasa natural yang terverifikasi langsung terhadap SQL database (Zero Hallucination)')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5" x-data="tradeAiChat()">
    <!-- Chat Area -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm flex flex-col h-[620px]">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-navy-900">Percakapan Analisis Database</h2>
                <p class="text-[11px] text-slate-500">Engine: <strong class="text-navy-900">{{ $providerMode }}</strong></p>
            </div>
            <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-semibold">
                Cross-Verified SQL
            </span>
        </div>

        <!-- Messages -->
        <div class="flex-1 overflow-y-auto p-5 space-y-4" id="chatScroll">
            <template x-if="messages.length === 0">
                <div class="text-center py-12 text-slate-400 text-sm">
                    <div class="w-12 h-12 rounded-2xl bg-navy-900/5 text-navy-900 mx-auto mb-3 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                    </div>
                    <p class="font-semibold text-navy-900">Pilih contoh pertanyaan di panel kanan atau ketik pertanyaan Anda.</p>
                    <p class="text-xs mt-1">Setiap jawaban dilengkapi bukti SQL, baris data, dan verifikasi angka otomatis.</p>
                </div>
            </template>

            <template x-for="(msg, i) in messages" :key="i">
                <div :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                    <div :class="msg.role === 'user' ? 'bg-navy-900 text-white max-w-[82%]' : 'bg-slate-50 border border-slate-200 text-slate-800 w-full max-w-[95%]'" class="rounded-2xl px-4 py-3 text-sm">
                        <template x-if="msg.role === 'user'">
                            <div x-text="msg.text"></div>
                        </template>
                        <template x-if="msg.role === 'ai'">
                            <div class="space-y-2.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                                          :class="statusBadge(msg.data.status)"
                                          x-text="statusLabel(msg.data.status)"></span>
                                    <span class="text-[10px] text-slate-400 font-mono" x-text="'intent: ' + msg.data.intent"></span>
                                    <span class="text-[10px] text-emerald-700 font-semibold" x-show="msg.data.verification?.passed">✓ Angka Terverifikasi DB</span>
                                </div>
                                <div class="whitespace-pre-line leading-relaxed text-sm" x-text="msg.data.answer"></div>

                                <!-- Collapsible Evidence Drawer -->
                                <div x-data="{ open: false }" class="pt-2 border-t border-slate-200">
                                    <button type="button" @click="open = !open" class="text-[11px] font-semibold text-navy-900 hover:underline flex items-center gap-1">
                                        <span x-text="open ? '▾ Sembunyikan Bukti Verifikasi Database' : '▸ Lihat Bukti SQL & Verifikasi Angka'"></span>
                                    </button>
                                    <div x-show="open" x-cloak class="mt-2 space-y-2 text-xs">
                                        <div x-show="msg.data.executed_sql">
                                            <div class="font-semibold text-slate-600 mb-1">SQL yang Dieksekusi:</div>
                                            <pre class="bg-navy-950 text-emerald-300 p-2.5 rounded-lg overflow-x-auto text-[11px]" x-text="msg.data.executed_sql"></pre>
                                        </div>
                                        <div x-show="msg.data.bindings?.length">
                                            <span class="font-semibold text-slate-600">Bindings:</span>
                                            <code class="bg-slate-200 px-1.5 py-0.5 rounded" x-text="JSON.stringify(msg.data.bindings)"></code>
                                        </div>
                                        <div x-show="msg.data.verification?.checked_numbers?.length">
                                            <span class="font-semibold text-slate-600">Angka Tervalidasi:</span>
                                            <code class="bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded" x-text="msg.data.verification.checked_numbers.join(', ')"></code>
                                        </div>
                                        <div x-show="msg.data.evidence_rows?.length">
                                            <div class="font-semibold text-slate-600 mb-1">Sampel Baris DB (<span x-text="msg.data.evidence_rows.length"></span>):</div>
                                            <pre class="bg-white border border-slate-200 p-2 rounded-lg overflow-x-auto max-h-40 text-[10px]" x-text="JSON.stringify(msg.data.evidence_rows, null, 2)"></pre>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <div x-show="loading" x-cloak class="text-xs text-slate-400 italic">Menjalankan query SQL dan memverifikasi jawaban...</div>
        </div>

        <!-- Input Bar -->
        <form @submit.prevent="send()" class="p-4 border-t border-slate-200 flex gap-2">
            <input type="text" x-model="question" placeholder="Tanyakan nilai ekspor, pertumbuhan produk, perbedaan sumber, atau neraca..."
                   class="flex-1 rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-navy-900 outline-none" required>
            <button type="submit" :disabled="loading" class="px-5 py-2.5 rounded-lg bg-navy-900 hover:bg-navy-800 disabled:opacity-50 text-white text-sm font-bold">
                Kirim
            </button>
        </form>
    </div>

    <!-- Right Info & Quick Prompts -->
    <div class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="text-sm font-bold text-navy-900 mb-3">Contoh Pertanyaan Uji</h3>
            <div class="space-y-2">
                @foreach($quickPrompts as $prompt)
                    <button type="button" @click="askPreset(@js($prompt))"
                            class="w-full text-left px-3 py-2 rounded-lg border border-slate-200 hover:border-navy-900 hover:bg-navy-900/5 text-xs text-slate-700 transition">
                        {{ $prompt }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="bg-navy-900 text-white rounded-xl p-5 text-xs space-y-2">
            <div class="font-bold text-gold-400 text-sm">Mekanisme Verifikasi Jawaban AI</div>
            <p class="text-slate-300 leading-relaxed">
                1. <strong>Domain & Intent Guard:</strong> Menolak pertanyaan di luar cakupan perdagangan (mis. cuaca, politik).
            </p>
            <p class="text-slate-300 leading-relaxed">
                2. <strong>Read-Only Grounded SQL:</strong> Setiap angka diambil dari baris <code>approved &amp; published</code> menggunakan satu sumber terpilih.
            </p>
            <p class="text-slate-300 leading-relaxed">
                3. <strong>Empty-Set Check:</strong> Jika database mengembalikan 0 baris (mis. negara Mars), AI jujur menyatakan data tidak tersedia.
            </p>
            <p class="text-slate-300 leading-relaxed">
                4. <strong>Numeric Cross-Verification:</strong> Jika LLM opsional aktif (<code>GEMINI_API_KEY</code>/<code>OPENAI_API_KEY</code>), seluruh angka pada draf jawaban dicocokkan ulang dengan hasil SQL; jika menyimpang, sistem otomatis kembali ke jawaban deterministik.
            </p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function tradeAiChat() {
    return {
        question: '',
        loading: false,
        messages: [],
        statusBadge(s) {
            if (s === 'verified_from_db') return 'bg-emerald-100 text-emerald-800';
            if (s === 'no_supporting_data') return 'bg-amber-100 text-amber-800';
            return 'bg-rose-100 text-rose-800';
        },
        statusLabel(s) {
            if (s === 'verified_from_db') return 'Terverifikasi dari DB';
            if (s === 'no_supporting_data') return 'Data Tidak Tersedia';
            return 'Di Luar Cakupan';
        },
        askPreset(text) {
            this.question = text;
            this.send();
        },
        async send() {
            const q = this.question.trim();
            if (!q || this.loading) return;
            this.messages.push({ role: 'user', text: q });
            this.question = '';
            this.loading = true;
            this.$nextTick(() => {
                const el = document.getElementById('chatScroll');
                el.scrollTop = el.scrollHeight;
            });

            try {
                const res = await fetch('{{ route("ai-assistant.ask") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ question: q })
                });
                const data = await res.json();
                this.messages.push({ role: 'ai', data });
            } finally {
                this.loading = false;
                this.$nextTick(() => {
                    const el = document.getElementById('chatScroll');
                    el.scrollTop = el.scrollHeight;
                });
            }
        }
    }
}
</script>
@endpush
