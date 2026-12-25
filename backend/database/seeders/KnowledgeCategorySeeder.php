<?php

namespace Database\Seeders;

use App\Models\KnowledgeCategory;
use Illuminate\Database\Seeder;

class KnowledgeCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'accounts-access' => 'Accounts and access',
            'hardware' => 'Hardware',
            'networking' => 'Networking',
            'software' => 'Software',
            'printers' => 'Printers and peripherals',
            'security' => 'Security',
        ] as $slug => $name) {
            if (! KnowledgeCategory::where('name', $name)->exists()) {
                KnowledgeCategory::firstOrCreate(['slug' => $slug], ['name' => $name]);
            }
        }
    }
}
