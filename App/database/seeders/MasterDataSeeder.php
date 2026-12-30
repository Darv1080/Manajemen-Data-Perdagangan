<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'name' => 'Budi Santoso',
                'email' => 'operator@kemenlu.go.id',
                'role' => 'operator',
                'password' => Hash::make('password123'),
            ],
            [
                'name' => 'Siti Rahayu',
                'email' => 'operator2@kemenlu.go.id',
                'role' => 'operator',
                'password' => Hash::make('password123'),
            ],
            [
                'name' => 'Dr. Hendra Wijaya',
                'email' => 'verifikator@kemenlu.go.id',
                'role' => 'verifikator',
                'password' => Hash::make('password123'),
            ],
            [
                'name' => 'Direktur Jenderal Perdagangan',
                'email' => 'viewer@kemenlu.go.id',
                'role' => 'viewer',
                'password' => Hash::make('password123'),
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(['email' => $user['email']], $user);
        }

        $sources = [
            [
                'code' => 'trade_map',
                'name' => 'Trade Map',
                'priority' => 1,
                'description' => 'International Trade Centre (ITC) Trade Map — sumber utama agregasi dashboard.',
                'is_active' => true,
            ],
            [
                'code' => 'un_comtrade',
                'name' => 'UN Comtrade',
                'priority' => 2,
                'description' => 'United Nations Comtrade Database — sumber pembanding internasional.',
                'is_active' => true,
            ],
            [
                'code' => 'bps',
                'name' => 'BPS Indonesia',
                'priority' => 3,
                'description' => 'Badan Pusat Statistik Republik Indonesia — rilis data nasional.',
                'is_active' => true,
            ],
        ];

        foreach ($sources as $source) {
            DataSource::updateOrCreate(['code' => $source['code']], $source);
        }

        $countries = [
            ['iso_code' => 'IDN', 'name' => 'Indonesia', 'region' => 'Southeast Asia'],
            ['iso_code' => 'CHN', 'name' => 'China', 'region' => 'East Asia'],
            ['iso_code' => 'JPN', 'name' => 'Japan', 'region' => 'East Asia'],
            ['iso_code' => 'USA', 'name' => 'United States of America', 'region' => 'North America'],
            ['iso_code' => 'GBR', 'name' => 'United Kingdom', 'region' => 'Europe'],
            ['iso_code' => 'SGP', 'name' => 'Singapore', 'region' => 'Southeast Asia'],
            ['iso_code' => 'IND', 'name' => 'India', 'region' => 'South Asia'],
            ['iso_code' => 'KOR', 'name' => 'South Korea', 'region' => 'East Asia'],
        ];

        foreach ($countries as $country) {
            Country::updateOrCreate(['name' => $country['name']], $country);
        }

        $products = [
            ['hs_code' => '1511', 'name' => 'Palm oil and its fractions (Minyak Kelapa Sawit)', 'chapter' => '15'],
            ['hs_code' => '2701', 'name' => 'Coal; briquettes, ovoids and similar solid fuels (Batu Bara)', 'chapter' => '27'],
            ['hs_code' => '7202', 'name' => 'Ferro-alloys (Feroaloi / Nikel Olahan)', 'chapter' => '72'],
            ['hs_code' => '4001', 'name' => 'Natural rubber, balata, gutta-percha (Karet Alam)', 'chapter' => '40'],
            ['hs_code' => '8517', 'name' => 'Telephone sets & telecom apparatus (Perangkat Telekomunikasi)', 'chapter' => '85'],
            ['hs_code' => '0901', 'name' => 'Coffee, whether or not roasted or decaffeinated (Kopi)', 'chapter' => '09'],
            ['hs_code' => '6403', 'name' => 'Footwear with outer soles of rubber or leather (Alas Kaki)', 'chapter' => '64'],
            ['hs_code' => '2603', 'name' => 'Copper ores and concentrates (Bijih Tembaga)', 'chapter' => '26'],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(['hs_code' => $product['hs_code']], $product);
        }
    }
}
