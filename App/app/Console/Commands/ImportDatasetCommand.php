<?php

namespace App\Console\Commands;

use Database\Seeders\DatasetImportSeeder;
use Illuminate\Console\Command;

class ImportDatasetCommand extends Command
{
    protected $signature = 'trade:import-dataset {--limit=0 : Batas jumlah produk per file (0 = impor seluruh baris)}';

    protected $description = 'Mengimpor file Excel Trade Map dari folder Dataset/ ke dalam database';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $this->info('Memulai impor Dataset/*.xls (limit per file: '.($limit === 0 ? 'ALL' : $limit).')...');

        DatasetImportSeeder::$limitProductsPerFile = $limit;
        $seeder = new DatasetImportSeeder;
        $seeder->run();

        $this->info('Selesai! Seluruh data baru telah disimpan tanpa duplikasi.');

        return self::SUCCESS;
    }
}
