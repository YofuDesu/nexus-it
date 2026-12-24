<?php

namespace Database\Seeders;

use App\Models\TicketCategory;
use Illuminate\Database\Seeder;

class TicketCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Hardware',
                'slug' => 'hardware',
                'description' => 'Computers, printers, and peripheral devices.',
            ],
            [
                'name' => 'Software',
                'slug' => 'software',
                'description' => 'Software installation and application issues.',
            ],
            [
                'name' => 'Network',
                'slug' => 'network',
                'description' => 'Internet, connectivity, and network issues.',
            ],
            [
                'name' => 'Account & Access',
                'slug' => 'account-access',
                'description' => 'User accounts, passwords, and access permissions.',
            ],
            [
                'name' => 'Security',
                'slug' => 'security',
                'description' => 'Malware, phishing, and other security incidents.',
            ],
            [
                'name' => 'Other',
                'slug' => 'other',
                'description' => 'Other IT support requests.',
            ],
        ];

        foreach ($categories as $category) {
            TicketCategory::updateOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }
}