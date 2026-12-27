#!/usr/bin/env bash
# Run from WSL. No dependency installs, upgrades, migrations or Git writes.
set -euo pipefail
cd "$(dirname "$0")/.."
for tool in git php composer node npm; do
  command -v "$tool" >/dev/null || { echo "Missing $tool"; exit 1; }
done
for file in backend/artisan backend/vendor/autoload.php backend/composer.lock frontend/package-lock.json frontend/node_modules/.bin/vite; do
  [[ -f "$file" ]] || { echo "Missing $file"; exit 1; }
done
if [[ -f backend/bootstrap/cache/config.php ]]; then
  echo "Clear cached configuration in your local backend before testing."
  exit 1
fi
for file in backend/.env backend/.env.testing frontend/.env; do
  git check-ignore -q "$file" || { echo "Check ignore rules for $file"; exit 1; }
done
tracked=$(git ls-files | grep -E '(^|/)(\.env($|\.)|auth\.json$|[^/]*\.key$|[^/]*\.sqlite$)' | grep -vE '(^|/)\.env\.example$' || true)
if [[ -n "$tracked" ]]; then
  echo "Review these tracked paths before committing"
  echo "$tracked"
  exit 1
fi
echo 'PASS environment file path checks'
(
  cd backend
  php artisan nexus:security-check
  # Confirm the effective testing connection before invoking any database tests.
  php artisan tinker --env=testing --execute='
    if (!app()->environment("testing") ||
        DB::connection()->getDriverName() !== "mysql" ||
        DB::connection()->getDatabaseName() !== "nexusittest" ||
        DB::connection()->getConfig("username") !== "nexus_it_test" ||
        DB::selectOne("SELECT DATABASE() AS db")->db !== "nexusittest") {
        throw new RuntimeException("Test database isolation check failed.");
    }
    echo "NEXUS_TEST_DATABASE_OK";
  ' | grep -F 'NEXUS_TEST_DATABASE_OK'
)
failed=0
run_check() {
  local folder=$1
  shift
  echo "Running $* in $folder"
  if (cd "$folder" && "$@"); then
    echo "PASS $*"
  else
    echo "CHECK FAILED $*"
    failed=1
  fi
}
run_check backend php artisan test
run_check frontend npm run lint
run_check frontend npm run build
run_check backend composer audit --locked
run_check frontend npm audit
git diff --cached --check || failed=1
exit "$failed"
