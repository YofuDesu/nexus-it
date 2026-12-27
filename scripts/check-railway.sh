#!/usr/bin/env bash
set -euo pipefail
origin=${1:-}
origin=${origin%/}
[[ "$origin" =~ ^https://[a-zA-Z0-9.-]+$ || "$origin" =~ ^http://127\.0\.0\.1:[0-9]+$ ]] || { echo 'Supply an HTTPS origin or local rehearsal URL.'; exit 1; }
umask 077
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
check() {
  local code
  code=$(curl -sS --max-time 25 -H "Origin: $origin" -H "Accept: ${3:-application/json}" -D "$tmp/headers" -o "$tmp/body" -w '%{http_code}' "$origin$1")
  [[ $code == "$2" ]] || { echo "Unexpected HTTP $code on $1 (expected $2)"; return 1; }
  echo "HTTP $code $1"
}
check /api/health 200
php -r '$data=json_decode(file_get_contents($argv[1]),true); exit(($data["status"]??null)==="online" && ($data["service"]??null)==="Nexus IT API" ? 0 : 1);' "$tmp/body"
check /api/auth/me 401
grep -Eiq '^cache-control:.*no-store' "$tmp/headers"
grep -Eiq '^x-content-type-options: *nosniff' "$tmp/headers"
check /api/reports/tickets 401
check /sanctum/csrf-cookie 204
grep -Eiq '^set-cookie: *XSRF-TOKEN=' "$tmp/headers"
if [[ $origin == https:* ]]; then
  grep -Ei '^set-cookie: *nexus_prod_session=' "$tmp/headers" > "$tmp/session"
  for attr in secure httponly samesite=lax; do grep -iq "; *$attr" "$tmp/session"; done
fi
for path in / /login /tickets/1 /assets /assets/1 /reports; do
  check "$path" 200 text/html
  grep -q 'id="root"' "$tmp/body"
done
js=$(grep -Eo 'src="/static/[a-zA-Z0-9._-]+\.js"' "$tmp/body" | head -1 | cut -d'"' -f2)
check "$js" 200 '*/*'
grep -Eiq '^content-type:.*javascript' "$tmp/headers"
check /static/missing-nexus-smoke.js 404
echo 'Deployment smoke checks passed.'
