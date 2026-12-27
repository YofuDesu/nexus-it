<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class SecurityCheck extends Command
{
    protected $signature = 'nexus:security-check {--production : Require production settings even on a local machine}';
    protected $description = 'Check effective configuration without printing credentials or changing settings';

    public function handle(): int
    {
        $production = $this->option('production') || ! app()->environment('local', 'testing');
        $url = (string) config('app.url');
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);
        $origin = $host.($port ? ':'.$port : '');
        $domains = array_map('trim', (array) config('sanctum.stateful', []));
        $checks = [
            'Application key configured' => filled(config('app.key')),
            'Session cookie HTTP-only' => config('session.http_only') === true,
            'Session cookie SameSite lax or strict' => in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Server-side session storage' => in_array(config('session.driver'), ['file', 'database', 'redis', 'memcached', 'dynamodb'], true)
                || (app()->environment('testing') && ! $production && config('session.driver') === 'array'),
            'Application URL has a host' => filled($host),
            'Sanctum has no wildcard domain' => ! str_contains(implode(',', $domains), '*'),
        ];

        if ($production) {
            $checks += [
                'Production environment' => app()->environment('production'),
                'Debug disabled' => config('app.debug') === false,
                'HTTPS application URL' => parse_url($url, PHP_URL_SCHEME) === 'https',
                'Secure session cookie' => config('session.secure') === true,
                'Host-only session cookie' => blank(config('session.domain')),
                'Session lifetime between 1 and 120 minutes' => in_array((int) config('session.lifetime'), range(1, 120), true),
                'Application host included in Sanctum' => in_array($origin, $domains, true),
                'Persistent cache for rate limits' => ! in_array(config('cache.default'), [null, 'array', 'null'], true),
                'MySQL connection uses a non-root account' => config('database.default') === 'mysql'
                    && ! in_array(strtolower(trim((string) config('database.connections.mysql.username'))), ['', 'root'], true),
            ];
        }

        $this->line($production ? 'Production configuration checks' : 'Development configuration checks');
        foreach ($checks as $name => $passed) {
            $this->line(($passed ? '[PASS] ' : '[FAIL] ').$name);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
