<?php

namespace Database\Seeders;

use App\Models\AssetCategory;
use Illuminate\Database\Seeder;

class AssetCategorySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['slug' => 'desktop', 'name' => 'Desktop'],
            ['slug' => 'laptop', 'name' => 'Laptop'],
            ['slug' => 'monitor', 'name' => 'Monitor'],
            ['slug' => 'printer', 'name' => 'Printer'],
            ['slug' => 'network-equipment', 'name' => 'Network Equipment'],
            ['slug' => 'peripheral', 'name' => 'Peripheral'],
        ];

        foreach ($rows as $row) {
            AssetCategory::firstOrCreate(['slug' => $row['slug']], $row);
        }
    }
}
