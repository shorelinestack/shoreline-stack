#!/usr/bin/env bash
set -euo pipefail
unset SSH_ORIGINAL_COMMAND
root=$(mktemp -d)
trap 'rm -rf -- "$root"' EXIT
# Exercise the receiver's rollback branch with isolated paths and a fake origin.
sed -e 's|^cd /srv/shoreline-portal$|cd "$sandbox"|' \
    -e 's/production:shoreline)/production:test-user)/' ops/receive.sh > "$root/receiver"
grep -Fxq 'cd "$sandbox"' "$root/receiver"
cd "$root"
export sandbox="$root"
mkdir -p shared/storage releases/{a,b} backups
for version in a b; do
    dir="releases/$version/public/build"
    mkdir -p "$dir/assets"
    echo "$version" > "$dir/assets/app-$version.js"
    printf '{"resources/js/app.js":{"file":"assets/app-%s.js"}}' "$version" > "$dir/manifest.json"
done
touch shared/.env
ln -s releases/a current
ln -s releases/b previous
id(){ echo test-user; }
curl(){
    [[ $(readlink current) != "${bad:-}" ]] || return 22
    local version
    version=$(basename "$(readlink current)")
    if [[ ${!#} == *.js ]]; then
        echo "${wrong_js:-$version}" > shared/probe.js
    else
        echo "data-page= /build/assets/app-${stale:-$version}.js" > shared/probe.html
    fi
}
export -f id curl
for failure in stale wrong_js; do
    if env "$failure=a" bash receiver production rollback; then exit 1; fi
    [[ $(readlink current) == releases/a && $(readlink previous) == releases/b ]]
done
bash receiver production rollback
[[ $(readlink current) == releases/b && $(readlink previous) == releases/a ]]
export bad=releases/a
if bash receiver production rollback; then exit 1; fi
[[ $(readlink current) == releases/b && $(readlink previous) == releases/a ]]
echo 'Rollback and failed origin probe recovery passed.'
