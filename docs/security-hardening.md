# Nexus IT security checks

Run bash scripts/security-check.sh from the project root in local WSL. It requires the existing installed dependencies, MySQL test account and Laravel Tinker. The preflight checks common tracked secret paths, effective session configuration and the selected test database. The existing DatabaseTestCase guard still runs inside PHPUnit. Only use a disposable test schema. The test suite rebuilds that schema.

Composer and npm contact their configured advisory services. Inspect any failures individually. Network failures leave audit results unknown. Review compatible upgrades in a separate change and rerun all checks. Avoid forced dependency upgrades. A passing audit does not cover private application logic or repository history.

## Credential rotation

Previously shared credentials must be replaced wherever still active. Never paste secrets or complete environment files into issues, screenshots or chat. Use unique password manager values. Do not use seed accounts or copy the local environment in production.

1. Stop local traffic and sign out of both staff accounts. In backend/.env set fresh, distinct DEV_ADMIN_PASSWORD and DEV_TECHNICIAN_PASSWORD values of 16–72 bytes. Keep both existing emails unchanged. Save the new values privately. Unset any same-named shell overrides.
2. From backend run php artisan config:clear followed by php artisan nexus:rotate-dev-staff. The command asks for confirmation. It verifies the two roles, checks the new passwords differ from the current passwords, and updates the two existing local users in a transaction. It records a console event for each account with no user actor. Run only when rotating both accounts. The normal seeder skips existing accounts.
3. Rotate exposed MySQL passwords through your local database administrator for the exact user and host. Update corresponding environment settings and verify php artisan migrate:status. Keep the isolated testing credentials separate. Do not put passwords in shell arguments or Git.
4. Inventory encrypted attributes, stored messages, backups and other encrypted data before replacing a disclosed Laravel application key. Recover or re-encrypt needed data in a controlled offline process. For a disposable local installation with no encrypted data to preserve, run php artisan key:generate from backend, then php artisan config:clear. Do not keep a disclosed key active as a fallback. Invalidate outstanding sessions on the actual session store and restart servers and workers. Password changes alone do not revoke existing sessions. Confirm old sessions require sign-in. Never generate a new key on every deployment.

## Runtime checks

Use two tabs on the same origin. Sign out in one and verify the other returns to login. Check that switching roles removes the previous navigation. BroadcastChannel sends no credentials. Switching back to a tab also verifies the profile. A network outage alone does not sign users out.

With the Laravel development server at 127.0.0.1 port 8000 run the following from a separate terminal. These requests use no account or credentials.

    curl -sS -D - -o /dev/null -H 'Accept: application/json' http://127.0.0.1:8000/api/auth/me
    curl -sS -o /dev/null -w 'HTTP %{http_code}\n' -H 'Accept: application/json' -H 'Content-Type: application/json' --data '{}' http://127.0.0.1:8000/api/auth/login

Expect 401 with private, no-store and nosniff on the first request. The second should be rejected by the web CSRF middleware, normally 419. Do not share cookie headers. Laravel normally bypasses CSRF verification during PHPUnit tests. Check a valid login via the actual SPA too.

## Deployment gate

Run php artisan nexus:security-check --production on the configured target. It should fail on a local environment. This checklist assumes the React client and API share a single HTTPS origin. Require APP_ENV=production, APP_DEBUG=false, a dedicated production key, HTTPS APP_URL, explicit SANCTUM_STATEFUL_DOMAINS, a host-only cookie, SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax and a session lifetime of at most 120 minutes. Use a non-root application account with limited grants and persistent rate-limit storage. For multiple instances share session and cache storage.

Verify HTTPS redirects, proxy trust, backups, secret storage and actual cookie flags on the host. Add HSTS only after validating HTTPS. The PHP middleware covers Laravel responses. Configure the static web server separately for the React document. Test a report-only content security policy first, including the current inline chart styles. Serve only the frontend build and Laravel public directory. Disable PHP expose_php and server debug pages. Review registration eligibility before making the service public. No change to the existing requester signup policy is made here.

References

- https://laravel.com/docs/13.x/sanctum
- https://laravel.com/docs/13.x/csrf
- https://laravel.com/docs/13.x/encryption
- https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html
