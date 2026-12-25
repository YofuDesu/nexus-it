<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class DevelopmentUserSeeder extends Seeder
{
    public function run(): void
    {
        if (
            ! app()->environment('local') ||
            DB::connection()->getDriverName() !== 'mysql' ||
            DB::connection()->getDatabaseName() !== 'nexusit'
        ) {
            throw new RuntimeException(
                'Development accounts require the local nexusit database.'
            );
        }

        $accounts = [
            [
                'name' => 'System Administrator',
                'email' => env('DEV_ADMIN_EMAIL'),
                'password' => env('DEV_ADMIN_PASSWORD'),
                'role' => 'administrator',
            ],
            [
                'name' => 'IT Technician',
                'email' => env('DEV_TECHNICIAN_EMAIL'),
                'password' => env('DEV_TECHNICIAN_PASSWORD'),
                'role' => 'technician',
            ],
        ];

        Validator::make(
            ['accounts' => $accounts],
            [
                'accounts.*.email' => [
                    'required',
                    'email',
                    'distinct:ignore_case',
                    'max:255',
                ],
                'accounts.*.password' => [
                    'required',
                    'string',
                    'min:12',
                    'max:72',
                    'distinct',
                ],
            ]
        )->validate();

        DB::transaction(function () use ($accounts) {
            foreach ($accounts as $account) {
                $role = Role::query()
                    ->where('slug', $account['role'])
                    ->firstOrFail();

                $existingUser = User::query()
                    ->where('email', $account['email'])
                    ->first();

                if ($existingUser) {
                    if ($existingUser->role_id !== $role->id) {
                        throw new RuntimeException(
                            'An existing account already uses this email with a different role.'
                        );
                    }

                    $this->command?->info(
                        "{$account['name']} already exists."
                    );

                    continue;
                }

                $user = new User([
                    'name' => $account['name'],
                    'email' => $account['email'],
                    'password' => Hash::make($account['password']),
                ]);

                $user->role()->associate($role);
                $user->email_verified_at = now();
                $user->saveOrFail();

                $this->command?->info(
                    "{$account['name']} created successfully."
                );
            }
        });
    }
}