#!/usr/bin/env bash
# Exercise the backup script on an isolated fake site with no network or WordPress connection.
set -euo pipefail
here=$(cd "$(dirname "$0")/../tools" && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/site/wp-content/plugins" "$tmp/bin"
cd "$tmp/site"
touch wp-config.php
echo original > wp-content/plugins/fixture
cat >"$tmp/bin/wp" <<'MOCK'
#!/usr/bin/env bash
case "$1 $2" in
    "eval "*) echo single ;;
    "option get") echo https://fixture.test ;;
    "db export") echo fixture >"$3" ;;
    "db import") grep -q fixture "$3" ;;
    "cache flush"|"rewrite flush"|"maintenance-mode activate"|"maintenance-mode deactivate") ;;
    *) exit 1 ;;
esac
MOCK
chmod 700 "$tmp/bin/wp"
export PATH="$tmp/bin:$PATH"
bash "$here/site-backup.sh" backup "$tmp/private"
echo modified > wp-content/plugins/fixture
if bash "$here/site-backup.sh" restore "$tmp/private" 2>/dev/null; then exit 1; fi
bash "$here/site-backup.sh" restore "$tmp/private" --replace-dedicated-site
grep -q original wp-content/plugins/fixture
echo 'Backup and guarded restore passed with simulated WP-CLI.'
