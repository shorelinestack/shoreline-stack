#!/bin/bash
# Install root-owned outside the release tree as a production-only forced SSH command.
set -euo pipefail
umask 027
case "${1:-}:$(id -un)" in
  production:shoreline) host=shorelinestack.com; keep=5 ;;
  *) exit 2 ;;
esac
cd /srv/shoreline-portal
base=$PWD
[[ -f shared/.env && -d shared/storage && -d releases && -d backups ]]
exec 9>shared/deploy.lock
flock -w 60 9
old=$(readlink current || true)
[[ -z $old || ( $old == releases/* && -d $old ) ]]
switch(){
    ln -s "$1" ".next-$$"
    mv -Tf ".next-$$" current
}
probe(){
    # Refresh PHP workers after either direction of the symlink switch.
    sudo -n /usr/bin/systemctl reload php8.4-fpm.service || { echo "PHP-FPM reload failed"; return 1; }
    for attempt in 1 2 3 4; do
        sleep 1
        check_origin && return 0
        echo "Origin check $attempt failed"
    done
    return 1
}
check_origin(){
    local asset
    asset=$(php -r 'echo json_decode(file_get_contents("current/public/build/manifest.json"),true,512,JSON_THROW_ON_ERROR)["resources/js/app.js"]["file"];') || return 1
    [[ $asset =~ ^assets/app-[a-zA-Z0-9_-]+\.js$ ]] || return 1
    local origin=(--noproxy '*' -fsS --max-time 20 --resolve "$host:443:127.0.0.1")
    curl "${origin[@]}" "https://$host/" -o "$base/shared/probe.html" || return 1
    grep -q 'data-page=' "$base/shared/probe.html" || { echo "Missing Inertia page"; return 1; }
    if ! grep -Fq "/build/$asset" "$base/shared/probe.html"; then
        echo "Expected /build/$asset. Observed:"
        grep -Eo '/build/assets/app-[a-zA-Z0-9_-]+\.js' "$base/shared/probe.html" | sort -u || true
        return 1
    fi
    curl "${origin[@]}" "https://$host/build/$asset" -o "$base/shared/probe.js" || return 1
    cmp -s "current/public/build/$asset" "$base/shared/probe.js" || { echo "JavaScript content mismatch"; return 1; }
}
if [[ ${2:-} == rollback && -z ${SSH_ORIGINAL_COMMAND:-} ]]; then
    next=$(readlink previous)
    [[ $next == releases/* && -d $next && -n $old ]]
else
    [[ ${SSH_ORIGINAL_COMMAND:-} =~ ^deploy\ ([0-9a-f]{40})\ ([1-9][0-9]*)$ ]]
    sha=${BASH_REMATCH[1]}
    run=${BASH_REMATCH[2]}
    last=$(cat shared/last-run 2>/dev/null || echo 0)
    ((run > last)) || { echo "Already deployed or superseded"; exit 1; }
    next="releases/$(date -u +%Y%m%d%H%M%S)-$run-$sha"
    mkdir "$next"
    trap 'echo "Deployment failed. Inspect $next before retrying." >&2' ERR
    tar -xzf - --no-same-owner --no-same-permissions -C "$next"
    (
        cd "$next"
        test -s public/build/manifest.json
        test -f vendor/autoload.php
        test ! -e .env
        ln -s ../../shared/.env .env
        mv storage storage-template
        ln -s ../../shared/storage storage
        php artisan package:discover --no-interaction
        php artisan config:cache
        # Apache needs static files only. Keep other release contents private.
        chmod o+x .
        chmod -R o+rX public
        db=$(php -r 'echo (require "bootstrap/cache/config.php")["database"]["connections"]["mysql"]["database"];')
        [[ $db == shorelinestack_portal ]]
        dump="$base/backups/${next##*/}.sql.gz"
        mysqldump --defaults-file="$base/shared/mysql.cnf" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF "$db" | gzip > "$dump"
        gzip -t "$dump"
        php artisan migrate --force --no-interaction
    )
fi
switch "$next"
if ! probe "$1"; then
    if [[ -n $old ]]; then
        switch "$old"
        echo "Restored prior code. Database unchanged by rollback."
        probe "$1"
    else
        unlink current
        echo "First release failed its origin check."
    fi
    exit 1
fi
if [[ -n $old ]]; then ln -sfn "$old" previous; fi
if [[ -n ${run:-} ]]; then echo "$run" > shared/last-run; fi
echo "Verified $host $next"
count=0
while read -r dir; do
    [[ $dir =~ ^releases/[0-9]{14}-[0-9]+-[0-9a-f]{40}$ ]] || continue
    count=$((count+1))
    if (( count > keep )) && [[ $dir != "$old" && $dir != "$next" ]]; then
        rm -rf -- "$dir"
        rm -f -- "backups/${dir##*/}.sql.gz"
    fi
done < <(find releases -mindepth 1 -maxdepth 1 -type d | sort -r)
