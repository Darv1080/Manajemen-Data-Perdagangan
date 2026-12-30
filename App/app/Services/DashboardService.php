<?php

namespace App\Services;

use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\RawImportRow;
use App\Models\TradeRecordVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public const CACHE_VERSION_KEY = 'dashboard_cache_version';

    public static function getCacheVersion(): int
    {
        if (! Cache::has(self::CACHE_VERSION_KEY)) {
            Cache::forever(self::CACHE_VERSION_KEY, 1);
        }

        return (int) Cache::get(self::CACHE_VERSION_KEY, 1);
    }

    public static function invalidateCache(): int
    {
        $next = self::getCacheVersion() + 1;
        Cache::forever(self::CACHE_VERSION_KEY, $next);

        return $next;
    }

    public function getDashboardData(array $filters = []): array
    {
        $sourceId = ! empty($filters['data_source_id'])
            ? (int) $filters['data_source_id']
            : (int) (DataSource::where('code', 'trade_map')->value('id') ?? DataSource::value('id'));

        $reporterId = ! empty($filters['reporter_country_id'])
            ? (int) $filters['reporter_country_id']
            : (int) (Country::where('name', 'Indonesia')->value('id') ?? Country::value('id'));

        $year = ! empty($filters['year']) ? (int) $filters['year'] : null;
        $productId = ! empty($filters['product_id']) ? (int) $filters['product_id'] : null;

        $cacheVersion = self::getCacheVersion();
        $cacheKey = sprintf(
            'dashboard:v%d:src:%d:rep:%d:yr:%s:prod:%s',
            $cacheVersion,
            $sourceId,
            $reporterId,
            $year ?? 'all',
            $productId ?? 'all'
        );

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($sourceId, $reporterId, $year, $productId, $cacheVersion, $cacheKey) {
            $source = DataSource::find($sourceId);
            $reporter = Country::find($reporterId);

            // Base query: ONLY published (approved + is_published=1) and SINGLE authoritative data source
            $baseQuery = function () use ($sourceId, $reporterId, $year, $productId) {
                $q = DB::table('trade_records as tr')
                    ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                    ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                    ->where('trv.is_published', 1)
                    ->where('tr.data_source_id', $sourceId)
                    ->where('tr.reporter_country_id', $reporterId);

                if ($year) {
                    $q->where('tr.year', $year);
                }
                if ($productId) {
                    $q->where('tr.product_id', $productId);
                }

                return $q;
            };

            // 1. KPI Summary
            $kpiRow = $baseQuery()
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN tr.trade_type = 'export' THEN trv.value_usd ELSE 0 END), 0) as total_export,
                    COALESCE(SUM(CASE WHEN tr.trade_type = 'import' THEN trv.value_usd ELSE 0 END), 0) as total_import,
                    COUNT(DISTINCT tr.id) as record_count,
                    COUNT(DISTINCT tr.partner_country_id) as partner_count,
                    COUNT(DISTINCT tr.product_id) as product_count
                ")
                ->first();

            $totalExport = (float) ($kpiRow->total_export ?? 0);
            $totalImport = (float) ($kpiRow->total_import ?? 0);
            $tradeBalance = $totalExport - $totalImport;

            // YoY export growth (compared to previous year when a year is selected, or 2024 vs 2023 otherwise)
            $compareYear = $year ?? 2024;
            $prevYear = $compareYear - 1;

            $yoyRows = DB::table('trade_records as tr')
                ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                ->where('trv.is_published', 1)
                ->where('tr.data_source_id', $sourceId)
                ->where('tr.reporter_country_id', $reporterId)
                ->where('tr.trade_type', 'export')
                ->whereIn('tr.year', [$prevYear, $compareYear])
                ->when($productId, fn ($q) => $q->where('tr.product_id', $productId))
                ->groupBy('tr.year')
                ->selectRaw('tr.year, SUM(trv.value_usd) as total_export')
                ->pluck('total_export', 'year');

            $prevExp = (float) ($yoyRows[$prevYear] ?? 0);
            $currExp = (float) ($yoyRows[$compareYear] ?? 0);
            $yoyGrowth = $prevExp > 0 ? round((($currExp - $prevExp) / $prevExp) * 100, 2) : null;

            // 2. Top 5 Partner Countries by total trade volume
            $topPartners = $baseQuery()
                ->join('countries as pc', 'tr.partner_country_id', '=', 'pc.id')
                ->groupBy('pc.id', 'pc.name')
                ->selectRaw("
                    pc.name as partner_name,
                    COALESCE(SUM(CASE WHEN tr.trade_type = 'export' THEN trv.value_usd ELSE 0 END), 0) as export_value,
                    COALESCE(SUM(CASE WHEN tr.trade_type = 'import' THEN trv.value_usd ELSE 0 END), 0) as import_value,
                    COALESCE(SUM(trv.value_usd), 0) as total_volume
                ")
                ->orderByDesc('total_volume')
                ->limit(5)
                ->get()
                ->map(fn ($r) => [
                    'partner' => $r->partner_name,
                    'export' => (float) $r->export_value,
                    'import' => (float) $r->import_value,
                    'total' => (float) $r->total_volume,
                    'balance' => (float) $r->export_value - (float) $r->import_value,
                ])
                ->values()
                ->all();

            // 3. Trend by Product & Year (uses selected product or top 5 products by total value)
            $trendProductIds = $productId
                ? [$productId]
                : DB::table('trade_records as tr')
                    ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                    ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                    ->where('trv.is_published', 1)
                    ->where('tr.data_source_id', $sourceId)
                    ->where('tr.reporter_country_id', $reporterId)
                    ->groupBy('tr.product_id')
                    ->selectRaw('tr.product_id, SUM(trv.value_usd) as total_val')
                    ->orderByDesc('total_val')
                    ->limit(5)
                    ->pluck('product_id')
                    ->all();

            $trendYears = DB::table('trade_records as tr')
                ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                ->where('trv.is_published', 1)
                ->where('tr.data_source_id', $sourceId)
                ->where('tr.reporter_country_id', $reporterId)
                ->distinct()
                ->orderBy('tr.year')
                ->pluck('tr.year')
                ->all();

            $trendRaw = empty($trendProductIds)
                ? collect()
                : DB::table('trade_records as tr')
                    ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                    ->join('products as p', 'tr.product_id', '=', 'p.id')
                    ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                    ->where('trv.is_published', 1)
                    ->where('tr.data_source_id', $sourceId)
                    ->where('tr.reporter_country_id', $reporterId)
                    ->whereIn('tr.product_id', $trendProductIds)
                    ->groupBy('p.hs_code', 'p.name', 'tr.year')
                    ->selectRaw('p.hs_code, p.name, tr.year, SUM(trv.value_usd) as total_value')
                    ->orderBy('p.hs_code')
                    ->orderBy('tr.year')
                    ->get();

            $productSeries = [];
            foreach ($trendRaw->groupBy('hs_code') as $hs => $items) {
                $first = $items->first();
                $yearMap = $items->pluck('total_value', 'year');
                $shortName = mb_strlen($first->name) > 28 ? mb_substr($first->name, 0, 28).'...' : $first->name;
                $productSeries[] = [
                    'hs_code' => $hs,
                    'label' => "HS {$hs} - {$shortName}",
                    'data' => array_map(fn ($y) => (float) ($yearMap[$y] ?? 0), $trendYears),
                ];
            }

            // Aggregate yearly export/import series too
            $yearlyFlow = DB::table('trade_records as tr')
                ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                ->where('trv.is_published', 1)
                ->where('tr.data_source_id', $sourceId)
                ->where('tr.reporter_country_id', $reporterId)
                ->when($productId, fn ($q) => $q->where('tr.product_id', $productId))
                ->groupBy('tr.year')
                ->orderBy('tr.year')
                ->selectRaw("
                    tr.year,
                    COALESCE(SUM(CASE WHEN tr.trade_type = 'export' THEN trv.value_usd ELSE 0 END), 0) as export_total,
                    COALESCE(SUM(CASE WHEN tr.trade_type = 'import' THEN trv.value_usd ELSE 0 END), 0) as import_total
                ")
                ->get();

            // 4. Multi-Source Comparison (records appearing in >= 2 sources)
            $multiSourceKeys = DB::table('trade_records as tr')
                ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                ->where('trv.is_published', 1)
                ->where('tr.reporter_country_id', $reporterId)
                ->when($year, fn ($q) => $q->where('tr.year', $year))
                ->when($productId, fn ($q) => $q->where('tr.product_id', $productId))
                ->groupBy('tr.reporter_country_id', 'tr.partner_country_id', 'tr.product_id', 'tr.year', 'tr.trade_type')
                ->havingRaw('COUNT(DISTINCT tr.data_source_id) >= 2')
                ->select('tr.partner_country_id', 'tr.product_id', 'tr.year', 'tr.trade_type')
                ->limit(10)
                ->get();

            $sourceComparisons = [];
            $allSources = DataSource::orderBy('priority')->get(['id', 'name']);

            foreach ($multiSourceKeys as $key) {
                $entries = DB::table('trade_records as tr')
                    ->join('trade_record_versions as trv', 'tr.current_version_id', '=', 'trv.id')
                    ->join('countries as pc', 'tr.partner_country_id', '=', 'pc.id')
                    ->join('products as p', 'tr.product_id', '=', 'p.id')
                    ->join('data_sources as ds', 'tr.data_source_id', '=', 'ds.id')
                    ->where('trv.status', TradeRecordVersion::STATUS_APPROVED)
                    ->where('trv.is_published', 1)
                    ->where('tr.reporter_country_id', $reporterId)
                    ->where('tr.partner_country_id', $key->partner_country_id)
                    ->where('tr.product_id', $key->product_id)
                    ->where('tr.year', $key->year)
                    ->where('tr.trade_type', $key->trade_type)
                    ->select('pc.name as partner', 'p.hs_code', 'ds.name as source_name', 'trv.value_usd')
                    ->get();

                if ($entries->count() < 2) {
                    continue;
                }

                $first = $entries->first();
                $valuesBySource = [];
                foreach ($entries as $e) {
                    $valuesBySource[$e->source_name] = (float) $e->value_usd;
                }

                $vals = array_values($valuesBySource);
                $minVal = min($vals);
                $maxVal = max($vals);

                $sourceComparisons[] = [
                    'label' => "{$first->partner} · HS {$first->hs_code} ({$key->year} ".ucfirst($key->trade_type).')',
                    'partner' => $first->partner,
                    'hs_code' => $first->hs_code,
                    'year' => $key->year,
                    'trade_type' => $key->trade_type,
                    'sources' => $valuesBySource,
                    'diff' => $maxVal - $minVal,
                    'diff_pct' => $minVal > 0 ? round((($maxVal - $minVal) / $minVal) * 100, 2) : 0,
                ];
            }

            // 5. Verification Status Breakdown (across ALL versions)
            $statusCounts = DB::table('trade_record_versions')
                ->groupBy('status')
                ->selectRaw('status, COUNT(*) as total')
                ->pluck('total', 'status');

            $duplicatesBlocked = RawImportRow::where('classification', 'exact_duplicate')->count();

            $verificationStats = [
                'approved' => (int) ($statusCounts[TradeRecordVersion::STATUS_APPROVED] ?? 0),
                'pending_verification' => (int) ($statusCounts[TradeRecordVersion::STATUS_PENDING] ?? 0),
                'rejected' => (int) ($statusCounts[TradeRecordVersion::STATUS_REJECTED] ?? 0),
                'superseded' => (int) ($statusCounts[TradeRecordVersion::STATUS_SUPERSEDED] ?? 0),
                'duplicates_blocked' => (int) $duplicatesBlocked,
            ];

            return [
                'filters' => [
                    'data_source_id' => $sourceId,
                    'source_name' => $source?->name ?? 'Trade Map',
                    'reporter_country_id' => $reporterId,
                    'reporter_name' => $reporter?->name ?? 'Indonesia',
                    'year' => $year,
                    'product_id' => $productId,
                ],
                'kpis' => [
                    'total_export' => $totalExport,
                    'total_import' => $totalImport,
                    'trade_balance' => $tradeBalance,
                    'balance_status' => $tradeBalance >= 0 ? 'Surplus' : 'Defisit',
                    'record_count' => (int) ($kpiRow->record_count ?? 0),
                    'partner_count' => (int) ($kpiRow->partner_count ?? 0),
                    'product_count' => (int) ($kpiRow->product_count ?? 0),
                    'yoy_export_growth_pct' => $yoyGrowth,
                    'yoy_period' => "{$prevYear} → {$compareYear}",
                ],
                'top_partners' => $topPartners,
                'product_trends' => [
                    'years' => $trendYears,
                    'series' => $productSeries,
                    'yearly_export' => $yearlyFlow->pluck('export_total')->map(fn ($v) => (float) $v)->all(),
                    'yearly_import' => $yearlyFlow->pluck('import_total')->map(fn ($v) => (float) $v)->all(),
                ],
                'source_comparisons' => [
                    'source_names' => $allSources->pluck('name')->all(),
                    'rows' => $sourceComparisons,
                ],
                'verification_stats' => $verificationStats,
                'cache_meta' => [
                    'cache_version' => $cacheVersion,
                    'cache_key' => $cacheKey,
                    'generated_at' => now()->toDateTimeString(),
                ],
            ];
        });
    }
}
