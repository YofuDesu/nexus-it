<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

final class RotateDevelopmentStaff extends Command
{
    protected $signature = 'nexus:rotate-dev-staff';
    protected $description = 'Apply changed local staff passwords to the two existing development accounts';

    public function handle(): int
    {
        if (! app()->environment('local') || app()->configurationIsCached()
            || DB::connection()->getDriverName() !== 'mysql'
            || DB::connection()->getDatabaseName() !== 'nexusit'
            || ! in_array(DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->error('Requires uncached local configuration and the local nexusit MySQL database.');

            return self::FAILURE;
        }

        $accounts = [];
        foreach (['administrator' => 'ADMIN', 'technician' => 'TECHNICIAN'] as $role => $prefix) {
            $email = env("DEV_{$prefix}_EMAIL");
            $password = env("DEV_{$prefix}_PASSWORD");
            if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
                || ! is_string($password) || strlen($password) < 16 || strlen($password) > 72
                || trim($password) !== $password || str_contains($password, "\0")) {
                $this->error('Check the development email and use a fresh password of 16–72 bytes for each role.');

                return self::FAILURE;
            }
            $accounts[$role] = [$email, $password];
        }
        if ($accounts['administrator'][1] === $accounts['technician'][1]) {
            $this->error('Use different passwords for the two accounts.');

            return self::FAILURE;
        }

        if (! $this->confirm('Update the two local staff accounts configured in .env?')) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($accounts) {
            foreach ($accounts as $role => [$email, $password]) {
                $user = User::where('email', $email)->lockForUpdate()->first();
                if (! $user || $user->role?->slug !== $role || Hash::check($password, $user->password)) {
                    throw new RuntimeException('Check account roles and change both passwords. No changes saved.');
                }
                $user->password = Hash::make($password);
                $user->remember_token = null;
                $user->saveOrFail();
                AuditLog::record(null, 'auth', 'staff_password_rotated', $user->id);
            }
        });

        $this->info('Both passwords changed. Existing server sessions require separate invalidation.');

        return self::SUCCESS;
    }
}
