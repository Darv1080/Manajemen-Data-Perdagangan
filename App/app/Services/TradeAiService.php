<?php

namespace App\Services;

use App\Models\Country;
use App\Models\DataSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class TradeAiService
{
    public function __construct(private readonly SqlSimulationService $sqlService) {}

    public function ask(string $question): array
    {
        $q = trim($question);
        $qLower = strtolower($q);

        if ($q === '') {
            return [
                'status' => 'out_of_scope',
                'intent' => 'empty',
                'answer' => 'Silakan masukkan pertanyaan seputar data perdagangan internasional Indonesia.',
                'executed_sql' => null,
                'bindings' => [],
                'evidence_rows' => [],
                'provider' => 'deterministic_grounded',
                'verification' => [
                    'passed' => true,
                    'method' => 'Input validation',
                    'policy' => 'No database query executed',
                    'checked_numbers' => [],
                ],
            ];
        }

        // 1. Out-of-scope detection (non-trade topics)
        $outOfScopeKeywords = [
            'cuaca', 'weather', 'hujan', 'resep', 'masak', 'politik', 'pemilu',
            'sepak bola', 'presiden', 'saham', 'crypto', 'bitcoin', 'puisi',
            'cerita', 'joke', 'lelucon', 'movie', 'film', 'lagu', 'ramalan', 'prediksi 2030',
        ];
        $tradeDomainKeywords = [
            'ekspor', 'export', 'impor', 'import', 'perdagangan', 'trade', 'neraca',
            'balance', 'surplus', 'defisit', 'mitra', 'partner', 'hs', 'produk',
            'komoditas', 'sumber', 'source', 'trade map', 'comtrade', 'bps',
            'revisi', 'riwayat', 'verifikasi', 'pending', 'rejected', 'duplikat',
            'pertumbuhan', 'growth', 'tertinggi', 'terbesar', 'nilai', 'china',
            'tiongkok', 'jepang', 'japan', 'singapura', 'singapore', 'india',
            'korea', 'inggris', 'united kingdom', 'amerika', 'united states', 'usa', 'uk',
        ];

        $hasOutOfScope = $this->containsAny($qLower, $outOfScopeKeywords);
        $hasTradeKeyword = $this->containsAny($qLower, $tradeDomainKeywords);

        if ($hasOutOfScope && ! $hasTradeKeyword) {
            return [
                'status' => 'out_of_scope',
                'intent' => 'out_of_scope',
                'answer' => 'Pertanyaan tersebut berada di luar cakupan data perdagangan internasional pada database SIM-Dagang Kemenlu RI. Saya hanya dapat menjawab pertanyaan yang memiliki data pendukung terverifikasi di database (nilai ekspor/impor, neraca, pertumbuhan produk, perbandingan antar-sumber, status verifikasi, dan riwayat revisi).',
                'executed_sql' => null,
                'bindings' => [],
                'evidence_rows' => [],
                'provider' => 'deterministic_grounded',
                'verification' => [
                    'passed' => true,
                    'method' => 'Intent & domain guard',
                    'policy' => 'Reject unsupported non-database questions (zero hallucination)',
                    'checked_numbers' => [],
                ],
            ];
        }

        // 2. Extract entities
        $entities = $this->extractEntities($qLower);
        $intent = $this->classifyIntent($qLower, $entities);

        // 3. Execute grounded read-only SQL query per intent
        $queryResult = $this->executeGroundedQuery($intent, $entities);

        if ($queryResult === null) {
            return [
                'status' => 'out_of_scope',
                'intent' => 'unknown',
                'answer' => 'Saya belum memiliki pemetaan kueri terverifikasi untuk pertanyaan tersebut. Coba tanyakan misalnya: "Berapa nilai ekspor Indonesia ke Jepang pada 2024?", "Produk apa yang pertumbuhan ekspornya tertinggi?", "Apakah terdapat perbedaan nilai antar-sumber?", atau "Bagaimana neraca perdagangan Indonesia?"',
                'executed_sql' => null,
                'bindings' => [],
                'evidence_rows' => [],
                'provider' => 'deterministic_grounded',
                'verification' => [
                    'passed' => true,
                    'method' => 'Intent & domain guard',
                    'policy' => 'Refuse ungrounded answers without SQL evidence',
                    'checked_numbers' => [],
                ],
            ];
        }

        $rows = $queryResult['rows'];
        $sql = $queryResult['sql'];
        $bindings = $queryResult['bindings'];

        if (empty($rows)) {
            return [
                'status' => 'no_supporting_data',
                'intent' => $intent,
                'answer' => $queryResult['empty_answer'] ?? 'Tidak ditemukan data terverifikasi di database yang sesuai dengan kriteria pertanyaan Anda. Sistem menolak mengarang angka tanpa dukungan database.',
                'executed_sql' => $sql,
                'bindings' => $bindings,
                'evidence_rows' => [],
                'provider' => 'deterministic_grounded',
                'verification' => [
                    'passed' => true,
                    'method' => 'Empty-set grounding check',
                    'policy' => 'If DB returns 0 rows, explicitly report no supporting data',
                    'checked_numbers' => [],
                ],
            ];
        }

        // 4. Build deterministic verified Indonesian answer directly from DB facts
        $deterministicAnswer = $queryResult['answer'];
        $finalAnswer = $deterministicAnswer;
        $provider = 'deterministic_grounded';
        $llmRejectedReason = null;

        // 5. Optional LLM enrichment (ONLY if API key configured) + mandatory numeric post-verification!
        $contextNumbers = $queryResult['context_numbers'] ?? [];
        $llmDraft = $this->tryOptionalLlmRewrite($q, $rows, $deterministicAnswer);
        if ($llmDraft !== null) {
            $check = $this->verifyAnswerAgainstFacts($llmDraft['text'], $rows, $contextNumbers);
            if ($check['passed']) {
                $finalAnswer = $llmDraft['text'];
                $provider = $llmDraft['provider'];
            } else {
                $llmRejectedReason = 'Draft LLM mengandung angka yang tidak cocok dengan fakta database: '.implode(', ', $check['unmatched_numbers']);
            }
        }

        // 6. Verify final answer numbers against DB evidence
        $verificationCheck = $this->verifyAnswerAgainstFacts($finalAnswer, $rows, $contextNumbers);

        return [
            'status' => 'verified_from_db',
            'intent' => $intent,
            'answer' => $finalAnswer,
            'executed_sql' => $sql,
            'bindings' => $bindings,
            'evidence_rows' => array_slice($rows, 0, 20),
            'provider' => $provider,
            'verification' => [
                'passed' => $verificationCheck['passed'],
                'method' => 'Deterministic SQL Grounding + Numeric Cross-Verification',
                'policy' => 'Every numerical claim is cross-checked against SQL result rows (tolerance ±0.05)',
                'checked_numbers' => $verificationCheck['matched_numbers'],
                'unmatched_numbers' => $verificationCheck['unmatched_numbers'],
                'llm_fallback_note' => $llmRejectedReason,
            ],
        ];
    }

    /**
     * Public verification guard: ensures every numerical figure in an answer string
     * is grounded in the database result rows (prevents LLM hallucination/contradiction).
     */
    public function verifyAnswerAgainstFacts(string $answerText, array $evidenceRows, array $contextNumbers = []): array
    {
        // Build set of allowed numbers from DB rows (plus rounded/formatted variants & derived totals/years)
        $allowedNumbers = array_map('floatval', $contextNumbers);
        $numericColumnsSum = [];

        foreach ($evidenceRows as $row) {
            foreach ((array) $row as $col => $val) {
                if (is_numeric($val)) {
                    $f = (float) $val;
                    $allowedNumbers[] = $f;
                    $allowedNumbers[] = round($f);
                    $allowedNumbers[] = round($f, 1);
                    $allowedNumbers[] = round($f, 2);
                    $numericColumnsSum[$col] = ($numericColumnsSum[$col] ?? 0.0) + $f;
                }
            }
        }

        // Also allow column sums (e.g. "total ekspor Indonesia ke Jepang 2024")
        foreach ($numericColumnsSum as $sum) {
            $allowedNumbers[] = $sum;
            $allowedNumbers[] = round($sum);
            $allowedNumbers[] = round($sum, 2);
        }

        // Also allow common contextual count numbers like row count
        $allowedNumbers[] = (float) count($evidenceRows);

        // Extract standalone numeric tokens (including "750.000", "850,000.50", "15.5", "2024")
        preg_match_all('/\b\d{1,3}(?:[.,]\d{3})+(?:[.,]\d+)?\b|\b\d+(?:[.,]\d+)?\b/', $answerText, $matches);
        $tokens = $matches[0] ?? [];

        $matched = [];
        $unmatched = [];

        foreach ($tokens as $token) {
            $num = $this->parseTokenNumber($token);
            if ($num === null) {
                continue;
            }
            // Small ordinal/list markers like 1., 2., 3. up to 5 are fine if matching index
            $isMatch = false;
            foreach ($allowedNumbers as $allowed) {
                if (abs($num - $allowed) <= 0.05) {
                    $isMatch = true;
                    break;
                }
            }
            if ($isMatch) {
                $matched[] = $token;
            } else {
                $unmatched[] = $token;
            }
        }

        return [
            'passed' => empty($unmatched),
            'matched_numbers' => array_values(array_unique($matched)),
            'unmatched_numbers' => array_values(array_unique($unmatched)),
        ];
    }

    private function extractEntities(string $qLower): array
    {
        $countryAliases = [
            'indonesia' => 'Indonesia',
            'china' => 'China',
            'tiongkok' => 'China',
            'cina' => 'China',
            'jepang' => 'Japan',
            'japan' => 'Japan',
            'singapura' => 'Singapore',
            'singapore' => 'Singapore',
            'india' => 'India',
            'korea selatan' => 'South Korea',
            'south korea' => 'South Korea',
            'korea' => 'South Korea',
            'amerika serikat' => 'United States of America',
            'united states' => 'United States of America',
            'amerika' => 'United States of America',
            'usa' => 'United States of America',
            'inggris' => 'United Kingdom',
            'united kingdom' => 'United Kingdom',
            'uk' => 'United Kingdom',
        ];

        $partner = null;
        // Detect any partner mentioned (ignore Indonesia unless checking unknown partner)
        foreach ($countryAliases as $alias => $canonical) {
            if ($canonical === 'Indonesia') {
                continue;
            }
            if (preg_match('/\b'.preg_quote($alias, '/').'\b/i', $qLower)) {
                $partner = $canonical;
                break;
            }
        }

        // Check for unrecognized country after "ke " or "dari " or "dengan " (for honest no-data response!)
        $unmatchedPartner = null;
        if (! $partner && preg_match('/\b(?:ke|dari|dengan|mitra)\s+([a-z]{3,20})\b/i', $qLower, $m)) {
            $candidate = strtolower($m[1]);
            $stopWords = ['indonesia', 'jepang', 'china', 'sumber', 'tahun', 'pada', 'produk', 'data', 'yang', 'dua', 'tiga', 'lima', 'negara', 'luar', 'dalam'];
            if (! in_array($candidate, $stopWords, true)) {
                $exists = Country::whereRaw('LOWER(name) = ?', [$candidate])->value('name');
                if ($exists) {
                    $partner = $exists;
                } else {
                    $unmatchedPartner = ucfirst($candidate);
                }
            }
        }

        $year = null;
        if (preg_match('/\b(20\d{2}|19\d{2})\b/', $qLower, $m)) {
            $year = (int) $m[1];
        }

        $hsCode = null;
        if (preg_match('/\bhs\s*(\d{4})\b/i', $qLower, $m)) {
            $hsCode = $m[1];
        } elseif (preg_match('/\b(\d{4})\b/', $qLower, $m) && (int) $m[1] !== $year) {
            $hsCode = $m[1];
        }

        $tradeType = null;
        if ($this->containsAny($qLower, ['ekspor', 'export'])) {
            $tradeType = 'export';
        } elseif ($this->containsAny($qLower, ['impor', 'import'])) {
            $tradeType = 'import';
        }

        $source = null;
        if (str_contains($qLower, 'un comtrade') || str_contains($qLower, 'comtrade')) {
            $source = 'UN Comtrade';
        } elseif (str_contains($qLower, 'bps')) {
            $source = 'BPS Indonesia';
        } elseif (str_contains($qLower, 'trade map')) {
            $source = 'Trade Map';
        }

        return compact('partner', 'unmatchedPartner', 'year', 'hsCode', 'tradeType', 'source');
    }

    private function classifyIntent(string $qLower, array $entities): string
    {
        if ($this->containsAny($qLower, ['perbedaan', 'selisih', 'beda', 'antar-sumber', 'antar sumber', 'multi-source', 'discrepancy', 'banding'])) {
            return 'source_discrepancy';
        }
        if ($this->containsAny($qLower, ['pertumbuhan', 'growth', 'naik tertinggi', 'tumbuh'])) {
            return 'top_export_growth';
        }
        if ($this->containsAny($qLower, ['riwayat', 'histori', 'history', 'revisi', 'perubahan nilai', 'versi'])) {
            return 'revision_history';
        }
        if ($this->containsAny($qLower, ['verifikasi', 'pending', 'menunggu', 'ditolak', 'rejected', 'status'])) {
            return 'verification_summary';
        }
        if ($this->containsAny($qLower, ['neraca', 'balance', 'surplus', 'defisit'])) {
            return 'trade_balance';
        }
        if ($this->containsAny($qLower, ['mitra terbesar', 'top partner', 'top 5', 'lima negara', 'partner terbesar'])) {
            return 'top_partners';
        }
        if ($entities['partner'] || $entities['unmatchedPartner'] || $entities['hsCode'] || $entities['tradeType'] || $entities['year']) {
            return 'specific_trade_value';
        }

        return 'unknown';
    }

    private function executeGroundedQuery(string $intent, array $entities): ?array
    {
        $defaultSourceId = (int) (DataSource::where('code', 'trade_map')->value('id') ?? 1);
        $sourceName = $entities['source'] ?? 'Trade Map';
        $sourceId = (int) (DataSource::where('name', $sourceName)->value('id') ?? $defaultSourceId);

        if ($intent === 'source_discrepancy') {
            $res = $this->sqlService->runQuery(2);
            $rows = $res['rows'];
            if (empty($rows)) {
                return ['sql' => $res['sql'], 'bindings' => [], 'rows' => [], 'empty_answer' => 'Tidak ditemukan perbedaan nilai antar-sumber pada data yang sudah dipublikasikan.'];
            }
            $lines = ["Ya, terdapat ".count($rows)." entitas perdagangan terpublikasi yang memiliki perbedaan nilai antar-sumber:"];
            foreach (array_slice($rows, 0, 5) as $r) {
                $lines[] = "• {$r['reporter']} → {$r['partner']} (HS {$r['hs_code']}, {$r['year']} {$r['trade_type']}): rentang USD ".number_format((float) $r['min_value_usd'], 0, ',', '.')." s.d. USD ".number_format((float) $r['max_value_usd'], 0, ',', '.')." (selisih USD ".number_format((float) $r['value_diff_usd'], 0, ',', '.')." / {$r['diff_pct']}%).";
            }

            return ['sql' => $res['sql'], 'bindings' => [], 'rows' => $rows, 'answer' => implode("\n", $lines)];
        }

        if ($intent === 'top_export_growth') {
            $res = $this->sqlService->runQuery(3, ['data_source_id' => $sourceId]);
            $rows = $res['rows'];
            if (empty($rows)) {
                return ['sql' => $res['sql'], 'bindings' => $res['bindings'], 'rows' => [], 'empty_answer' => "Tidak ditemukan data pertumbuhan ekspor 2023 → 2024 pada sumber {$sourceName}."];
            }
            $top = $rows[0];
            $lines = ["Berdasarkan data terverifikasi sumber {$sourceName} (2023 → 2024), produk dengan pertumbuhan ekspor tertinggi adalah HS {$top['hs_code']} ({$top['product_name']}) dengan pertumbuhan {$top['growth_pct']}% (USD ".number_format((float) $top['export_2023'], 0, ',', '.')." → USD ".number_format((float) $top['export_2024'], 0, ',', '.').").", "Daftar Top ".count($rows)." pertumbuhan ekspor:"];
            foreach ($rows as $r) {
                $lines[] = "• HS {$r['hs_code']}: {$r['growth_pct']}% (naik USD ".number_format((float) $r['growth_usd'], 0, ',', '.').")";
            }

            return ['sql' => $res['sql'], 'bindings' => $res['bindings'], 'rows' => $rows, 'answer' => implode("\n", $lines), 'context_numbers' => [2023, 2024]];
        }

        if ($intent === 'trade_balance') {
            $res = $this->sqlService->runQuery(4, ['data_source_id' => $sourceId]);
            $rows = $res['rows'];
            if ($entities['partner']) {
                $rows = array_values(array_filter($rows, fn ($r) => strtolower($r['partner_country']) === strtolower($entities['partner'])));
            }
            if (empty($rows)) {
                return ['sql' => $res['sql'], 'bindings' => $res['bindings'], 'rows' => [], 'empty_answer' => 'Data neraca perdagangan yang diminta tidak tersedia di database terverifikasi.'];
            }
            $lines = ["Neraca perdagangan Indonesia (sumber: {$sourceName}, versi terpublikasi):"];
            foreach (array_slice($rows, 0, 5) as $r) {
                $lines[] = "• {$r['partner_country']}: Ekspor USD ".number_format((float) $r['total_export_usd'], 0, ',', '.')." | Impor USD ".number_format((float) $r['total_import_usd'], 0, ',', '.')." | Neraca USD ".number_format((float) $r['trade_balance_usd'], 0, ',', '.')." ({$r['balance_status']})";
            }

            return ['sql' => $res['sql'], 'bindings' => $res['bindings'], 'rows' => $rows, 'answer' => implode("\n", $lines)];
        }

        if ($intent === 'revision_history') {
            $hs = $entities['hsCode'] ?? '1511';
            $partner = $entities['partner'] ?? 'China';
            $year = $entities['year'] ?? 2024;
            $res = $this->sqlService->runQuery(5, [
                'hs_code' => $hs,
                'partner' => $partner,
                'year' => $year,
                'source' => $sourceName,
            ]);
            $rows = $res['rows'];
            if (empty($rows)) {
                return ['sql' => $res['sql'], 'bindings' => $res['bindings'], 'rows' => [], 'empty_answer' => "Tidak ditemukan riwayat versi untuk HS {$hs}, mitra {$partner}, tahun {$year}, sumber {$sourceName}."];
            }
            $lines = ["Riwayat perubahan nilai untuk Indonesia → {$partner}, HS {$hs}, tahun {$year} ({$sourceName}):"];
            foreach ($rows as $r) {
                $lines[] = "• Versi v{$r['version_number']}: USD ".number_format((float) $r['value_usd'], 0, ',', '.')." — status: {$r['status']} ({$r['change_type']})";
            }

            return ['sql' => $res['sql'], 'bindings' => $res['bindings'], 'rows' => $rows, 'answer' => implode("\n", $lines), 'context_numbers' => [(int) $year]];
        }

        if ($intent === 'verification_summary') {
            $sql = 'SELECT status, COUNT(*) AS total FROM trade_record_versions GROUP BY status ORDER BY total DESC';
            $rows = array_map(fn ($r) => (array) $r, DB::select($sql));
            $lines = ['Ringkasan jumlah data berdasarkan status verifikasi saat ini:'];
            foreach ($rows as $r) {
                $lines[] = "• {$r['status']}: {$r['total']} versi";
            }

            return ['sql' => $sql, 'bindings' => [], 'rows' => $rows, 'answer' => implode("\n", $lines)];
        }

        if ($intent === 'top_partners') {
            $sql = "SELECT pc.name AS partner, ROUND(SUM(trv.value_usd), 2) AS total_volume_usd
FROM trade_records tr
INNER JOIN trade_record_versions trv ON tr.current_version_id = trv.id
INNER JOIN countries pc ON tr.partner_country_id = pc.id
WHERE tr.data_source_id = ? AND trv.status = 'approved' AND trv.is_published = 1
GROUP BY pc.name
ORDER BY total_volume_usd DESC
LIMIT 5";
            $rows = array_map(fn ($r) => (array) $r, DB::select($sql, [$sourceId]));
            $lines = ["Lima negara mitra perdagangan terbesar Indonesia (sumber: {$sourceName}):"];
            foreach ($rows as $r) {
                $lines[] = "• {$r['partner']}: USD ".number_format((float) $r['total_volume_usd'], 0, ',', '.');
            }

            return ['sql' => $sql, 'bindings' => [$sourceId], 'rows' => $rows, 'answer' => implode("\n", $lines)];
        }

        if ($intent === 'specific_trade_value') {
            if ($entities['unmatchedPartner']) {
                return [
                    'sql' => 'SELECT 1 FROM countries WHERE LOWER(name) = ?',
                    'bindings' => [strtolower($entities['unmatchedPartner'])],
                    'rows' => [],
                    'empty_answer' => "Data perdagangan untuk negara mitra '{$entities['unmatchedPartner']}' tidak tersedia di database terverifikasi SIM-Dagang Kemenlu RI. Saya tidak dapat mengarang nilai tanpa data pendukung.",
                ];
            }

            $where = ["rc.name = 'Indonesia'", 'tr.data_source_id = ?', "trv.status = 'approved'", 'trv.is_published = 1'];
            $bindings = [$sourceId];

            if ($entities['partner']) {
                $where[] = 'pc.name = ?';
                $bindings[] = $entities['partner'];
            }
            if ($entities['year']) {
                $where[] = 'tr.year = ?';
                $bindings[] = $entities['year'];
            }
            if ($entities['tradeType']) {
                $where[] = 'tr.trade_type = ?';
                $bindings[] = $entities['tradeType'];
            }
            if ($entities['hsCode']) {
                $where[] = 'p.hs_code = ?';
                $bindings[] = $entities['hsCode'];
            }

            $whereSql = implode(' AND ', $where);
            $sql = "SELECT rc.name AS reporter, pc.name AS partner, p.hs_code, p.name AS product_name, tr.year, tr.trade_type, ds.name AS source_name, trv.value_usd
FROM trade_records tr
INNER JOIN trade_record_versions trv ON tr.current_version_id = trv.id
INNER JOIN countries rc ON tr.reporter_country_id = rc.id
INNER JOIN countries pc ON tr.partner_country_id = pc.id
INNER JOIN products p ON tr.product_id = p.id
INNER JOIN data_sources ds ON tr.data_source_id = ds.id
WHERE {$whereSql}
ORDER BY trv.value_usd DESC";

            $rows = array_map(fn ($r) => (array) $r, DB::select($sql, $bindings));

            if (empty($rows)) {
                $descParts = array_filter([
                    $entities['tradeType'] ? strtoupper($entities['tradeType']) : null,
                    $entities['partner'] ? "mitra {$entities['partner']}" : null,
                    $entities['hsCode'] ? "HS {$entities['hsCode']}" : null,
                    $entities['year'] ? "tahun {$entities['year']}" : null,
                    "sumber {$sourceName}",
                ]);

                return [
                    'sql' => $sql,
                    'bindings' => $bindings,
                    'rows' => [],
                    'empty_answer' => 'Data terverifikasi untuk kriteria ('.implode(', ', $descParts).') belum tersedia di database. Sistem menolak memberikan estimasi atau angka tanpa bukti database.',
                ];
            }

            $total = array_sum(array_map(fn ($r) => (float) $r['value_usd'], $rows));
            $labelType = $entities['tradeType'] === 'export' ? 'ekspor' : ($entities['tradeType'] === 'import' ? 'impor' : 'perdagangan');
            $partnerText = $entities['partner'] ? " ke/dari {$entities['partner']}" : '';
            $yearText = $entities['year'] ? " pada tahun {$entities['year']}" : '';

            $lines = ["Berdasarkan data terverifikasi (sumber: {$sourceName}), total nilai {$labelType} Indonesia{$partnerText}{$yearText} adalah USD ".number_format($total, 0, ',', '.')." dari ".count($rows)." baris data:"];
            foreach (array_slice($rows, 0, 5) as $r) {
                $lines[] = "• HS {$r['hs_code']} ({$r['partner']}, {$r['year']} {$r['trade_type']}): USD ".number_format((float) $r['value_usd'], 0, ',', '.');
            }

            return ['sql' => $sql, 'bindings' => $bindings, 'rows' => $rows, 'answer' => implode("\n", $lines)];
        }

        return null;
    }

    private function tryOptionalLlmRewrite(string $question, array $rows, string $fallback): ?array
    {
        $geminiKey = env('GEMINI_API_KEY');
        if (! empty($geminiKey)) {
            try {
                $prompt = "Anda adalah asisten analis data perdagangan Kemenlu RI. Jawab pertanyaan pengguna dalam Bahasa Indonesia secara ringkas dan faktual HANYA menggunakan angka dari data JSON berikut. Dilarang mengarang angka lain.\n\nPertanyaan: {$question}\nData DB (JSON): ".json_encode(array_slice($rows, 0, 10));
                $resp = Http::timeout(10)->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}", [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                ]);
                if ($resp->successful()) {
                    $text = $resp->json('candidates.0.content.parts.0.text');
                    if (is_string($text) && trim($text) !== '') {
                        return ['text' => trim($text), 'provider' => 'gemini_verified'];
                    }
                }
            } catch (\Throwable) {
                // Fall back cleanly to deterministic answer
            }
        }

        $openAiKey = env('OPENAI_API_KEY');
        if (! empty($openAiKey)) {
            try {
                $resp = Http::timeout(10)->withToken($openAiKey)->post('https://api.openai.com/v1/chat/completions', [
                    'model' => 'gpt-4o-mini',
                    'messages' => [
                        ['role' => 'system', 'content' => 'Jawab dalam Bahasa Indonesia secara ringkas HANYA menggunakan angka dari JSON data database berikut. Dilarang mengarang angka baru.'],
                        ['role' => 'user', 'content' => "Pertanyaan: {$question}\nData DB: ".json_encode(array_slice($rows, 0, 10))],
                    ],
                ]);
                if ($resp->successful()) {
                    $text = $resp->json('choices.0.message.content');
                    if (is_string($text) && trim($text) !== '') {
                        return ['text' => trim($text), 'provider' => 'openai_verified'];
                    }
                }
            } catch (\Throwable) {
                // Fall back cleanly to deterministic answer
            }
        }

        return null;
    }

    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function parseTokenNumber(string $token): ?float
    {
        $s = trim($token);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^\d+,\d+$/', $s)) {
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }
}
