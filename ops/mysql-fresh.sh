#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ ${GITHUB_ACTIONS:-} == true || ${LOCAL_DISPOSABLE_MYSQL:-} == true ]]
[[ $APP_ENV == testing && $DB_CONNECTION == mysql && $DB_HOST == 127.0.0.1 ]]
[[ $DB_PORT == 33068 || $DB_PORT == 33069 ]]
[[ $DB_DATABASE == shoreline_rehearsal && -z $DB_URL && ! -f bootstrap/cache/config.php ]]
export MYSQL_PWD="$DB_PASSWORD"
options=(--no-defaults --protocol=TCP --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USERNAME")
sql(){ mysql "${options[@]}" -N -B "$@"; }
[[ $(sql -e 'SELECT VERSION()') == 8.0.* ]]
sql -e 'CREATE DATABASE shoreline_clean CHARACTER SET utf8mb4; CREATE DATABASE shoreline_clean_restore CHARACTER SET utf8mb4'
export DB_DATABASE=shoreline_clean
php artisan migrate --force --no-interaction
backup="$RUNNER_TEMP/clean.sql.gz"
mysqldump "${options[@]}" --single-transaction --no-tablespaces --set-gtid-purged=OFF "$DB_DATABASE" | gzip > "$backup"
gzip -dc "$backup" | sql shoreline_clean_restore
for db in shoreline_clean shoreline_clean_restore; do
    [[ $(sql "$db" -e 'SELECT COUNT(*) FROM migrations') == "$(find database/migrations -name '*.php' | wc -l | tr -d ' ')" ]]
    for table in users inquiries projects estimates payments; do
        [[ $(sql "$db" -e "SELECT COUNT(*) FROM $table") == 0 ]]
    done
done
echo 'Verified clean install and restore with no users, inquiries, projects, estimates or payments.'
