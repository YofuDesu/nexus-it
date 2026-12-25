<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $rows = [
            ['code' => 'HQ-STOCK', 'name' => 'Stockroom', 'site' => 'Demo HQ'],
            ['code' => 'HQ-F02', 'name' => 'Second floor office', 'site' => 'Demo HQ'],
            ['code' => 'HQ-BENCH', 'name' => 'Service bench', 'site' => 'Demo HQ'],
        ];

        foreach ($rows as $row) {
            Location::firstOrCreate(['code' => $row['code']], $row);
        }
    }
}
