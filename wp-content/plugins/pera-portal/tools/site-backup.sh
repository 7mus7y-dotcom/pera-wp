#!/usr/bin/env bash
# Dedicated, single-site installations only. Run from the WordPress root.
set -euo pipefail
umask 077
mode=${1:?backup or restore}
dest=$(realpath -m "${2:?private backup directory outside the web root}")
root=$(pwd -P)
[[ -f wp-config.php && -d wp-content && "$root" != / ]] || exit 1
[[ "$dest/" != "$root/"* && "$dest" != / ]] || exit 1
[[ "$(wp eval 'echo is_multisite() ? "network" : "single";')" == single ]] || exit 1
case "$mode" in
backup)
    mkdir -m 700 -- "$dest"
    wp option get siteurl > "$dest/siteurl"
    wp db export "$dest/site.sql" --single-transaction --quick
    tar -czf "$dest/content.tgz" wp-content
    (cd "$dest" && sha256sum siteurl site.sql content.tgz > SHA256SUMS)
    ;;
restore)
    [[ "${3:-}" == --replace-dedicated-site ]] || { echo 'Explicit restore flag required.' >&2; exit 1; }
    (cd "$dest" && sha256sum -c SHA256SUMS)
    [[ "$(wp option get siteurl)" == "$(cat "$dest/siteurl")" ]] || exit 1
    # Preserve current database and content before replacing either.
    bash "$0" backup "$dest-before-$(date +%Y%m%d%H%M%S)"
    stage=$(mktemp -d "$(dirname "$dest")/restore.XXXXXXXX")
    tar -xzf "$dest/content.tgz" -C "$stage"
    [[ -d "$stage/wp-content/plugins" ]] || exit 1
    wp maintenance-mode activate
    mv wp-content "$stage/original"
    mv "$stage/wp-content" wp-content
    wp db import "$dest/site.sql" --skip-plugins --skip-themes
    wp cache flush
    wp rewrite flush
    wp maintenance-mode deactivate
    echo "Previous content retained in $stage/original"
    ;;
*) exit 1 ;;
esac
