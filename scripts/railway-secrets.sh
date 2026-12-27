#!/usr/bin/env bash
set -euo pipefail
umask 077
command -v php >/dev/null
folder="$HOME/.config/nexus-it/railway"
mkdir -p "$(dirname "$folder")"
mkdir "$folder" || { echo 'Existing deployment credentials were left untouched.'; exit 1; }
php -r '
$dir=$argv[1];
$db="MYSQL_DATABASE=nexus_production\nMYSQL_USER=nexus_app\nMYSQL_ROOT_HOST=localhost\n";
$db.="MYSQL_ROOT_PASSWORD=".bin2hex(random_bytes(32))."\nMYSQL_PASSWORD=".bin2hex(random_bytes(32))."\n";
$web="PORT=8080\nAPP_KEY=base64:".base64_encode(random_bytes(32))."\n";
if (!file_put_contents($dir."/database.env", $db) || !file_put_contents($dir."/web.env", $web)) exit(1);
' "$folder"
cat >> "$folder/web.env" <<'VARS'
DB_HOST=${{MySQL.RAILWAY_PRIVATE_DOMAIN}}
DB_PASSWORD=${{MySQL.MYSQL_PASSWORD}}
NEXUS_SEED_REFERENCE_DATA=true
VARS
echo "Created private database.env and web.env in $folder. Keep both out of Git and chat."
