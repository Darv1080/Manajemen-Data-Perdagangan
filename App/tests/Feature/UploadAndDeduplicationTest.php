<?php

namespace Tests\Feature;

use App\Models\UploadBatch;
use App\Models\User;
use App\Services\FileImportService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PdfSampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UploadAndDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(PdfSampleDataSeeder::class);
    }

    public function test_csv_preview_classifies_new_duplicate_multisource_revision_and_invalid(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $service = app(FileImportService::class);

        $csv = implode("\n", [
            'reporter,partner,hs_code,year,trade_type,value_usd,source',
            'Indonesia,China,1511,2024,Export,850000,Trade Map',       // exact_duplicate (PDF ID 1)
            'Indonesia,Singapore,9999,2024,Export,55000,Trade Map',    // new
            'Indonesia,Singapore,9999,2024,Export,55000,Trade Map',    // exact_duplicate (in-file)
            'Indonesia,China,1511,2024,Export,865000,BPS Indonesia',   // revision (same source BPS exists at 845k)
            'Indonesia,China,1511,2024,Export,890000,World Bank',      // multi_source (new source)
            'Indonesia,,1511,2024,Export,-10,Trade Map',               // invalid
        ]);

        $file = UploadedFile::fake()->createWithContent('test_upload.csv', $csv);
        $preview = $service->previewUpload($file, $operator);

        $this->assertFalse($preview['is_duplicate_file']);
        $this->assertEquals(6, $preview['counts']['total']);
        $this->assertEquals(1, $preview['counts']['new']);
        $this->assertEquals(2, $preview['counts']['exact_duplicate']);
        $this->assertEquals(1, $preview['counts']['revision']);
        $this->assertEquals(1, $preview['counts']['multi_source']);
        $this->assertEquals(1, $preview['counts']['invalid']);

        // Commit batch
        $commit = $service->commitBatch($preview['batch'], $operator, true);
        $this->assertEquals(2, $commit['committed_new']);
        $this->assertEquals(1, $commit['committed_revisions']);

        // Re-upload EXACT same file -> blocked by SHA-256 file_hash!
        $fileAgain = UploadedFile::fake()->createWithContent('test_upload_copy.csv', $csv);
        $previewAgain = $service->previewUpload($fileAgain, $operator);

        $this->assertTrue($previewAgain['is_duplicate_file']);
        $this->assertEquals('duplicate_file_blocked', $previewAgain['batch']->status);
    }

    public function test_can_parse_real_trade_map_xls_from_dataset_folder(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $path = base_path('Dataset/United_Kingdom_export_clean.xls');
        $this->assertFileExists($path);

        $service = app(FileImportService::class);
        $preview = $service->previewUpload($path, $operator, [
            'reporter' => 'Indonesia',
            'partner' => 'United Kingdom',
            'trade_type' => 'export',
            'source' => 'Trade Map',
            'max_products' => 5,
        ], 'United_Kingdom_export_clean.xls');

        $this->assertGreaterThan(0, $preview['counts']['total']);
        $this->assertEquals('trade_map_xls', $preview['batch']->format);
        $this->assertEquals(0, $preview['counts']['invalid']);
    }
}
