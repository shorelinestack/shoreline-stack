#!/usr/bin/env bash
# Run only against a disposable MySQL service.
set -euo pipefail
umask 077
[[ ${GITHUB_ACTIONS:-} == true || ${LOCAL_DISPOSABLE_MYSQL:-} == true ]]
[[ $APP_ENV == testing && $DB_CONNECTION == mysql ]]
[[ $DB_DATABASE == shoreline_rehearsal && $DB_HOST == 127.0.0.1 && $DB_PORT == 33068 ]]
[[ -z $DB_URL && ! -f bootstrap/cache/config.php ]]
export MYSQL_PWD="$DB_PASSWORD"
options=(--no-defaults --protocol=TCP --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USERNAME")
sql(){ mysql "${options[@]}" -N -B "$@"; }
[[ $(sql "$DB_DATABASE" -e 'SHOW TABLES') == '' ]]
[[ $(sql -e 'SELECT VERSION()') == 8.0.* ]]
sql -e 'CREATE DATABASE shoreline_restore'
paths=()
for migration in database/migrations/*.php; do
    paths+=("--path=$migration")
    if [[ $migration == */2026_12_31_000009_* ]]; then break; fi
done
php artisan migrate --force "${paths[@]}"
sql "$DB_DATABASE" <<'SQL'
INSERT INTO users (name,email,password) VALUES ('Demo','example@example.test','disabled');
INSERT INTO inquiries (type,name,email,message) VALUES ('quote','Demo','example@example.test','Original');
INSERT INTO estimates (user_id,title,scope,amount_cents,terms,due_date,status)
VALUES (1,'Inventory','Import',50000,'Fixed','2030-01-01','accepted'),
       (1,'Mobile','Preview',25000,'Fixed','2030-02-01','pending');
INSERT INTO projects (user_id,estimate_id,admin_notes) VALUES (1,1,'private rehearsal note');
INSERT INTO payments (project_id,label,amount_cents,invoice_url,invoice_key)
VALUES (1,'Deposit',12000,'https://invoice.example.test/demo',REPEAT('a',64));
SQL
backup="$RUNNER_TEMP/shoreline-rehearsal.sql.gz"
mysqldump "${options[@]}" --single-transaction --no-tablespaces --set-gtid-purged=OFF "$DB_DATABASE" | gzip > "$backup"
gzip -t "$backup"
php artisan migrate --force
[[ $(sql "$DB_DATABASE" -e "SELECT message FROM inquiries WHERE id=1") == Original ]]
[[ $(sql "$DB_DATABASE" -e "INSERT INTO inquiries (type,name,email,message) VALUES ('quote','Demo','example@example.test','New'); SELECT LAST_INSERT_ID()") == 3388 ]]
[[ $(sql "$DB_DATABASE" -e "SELECT COUNT(*) FROM estimates e JOIN projects p ON e.project_id=p.id AND e.user_id=p.user_id") == 2 ]]
[[ $(sql "$DB_DATABASE" -e "SELECT COUNT(*) FROM estimates WHERE id=1 AND project_id=1 AND status='converted' AND amount_cents=50000") == 1 ]]
[[ $(sql "$DB_DATABASE" -e "SELECT status FROM estimates WHERE id=2") == pending ]]
[[ $(sql "$DB_DATABASE" -e "SELECT COUNT(*) FROM project_tasks") == 1 ]]
[[ $(sql "$DB_DATABASE" -e "SELECT amount_cents FROM project_tasks WHERE project_id=1 AND estimate_id=1") == 50000 ]]
[[ $(sql "$DB_DATABASE" -e "SELECT COUNT(*) FROM projects WHERE id=1 AND title='Inventory' AND admin_notes <> 'private rehearsal note'") == 1 ]]
[[ $(sql "$DB_DATABASE" -e 'SELECT amount_cents FROM payments WHERE project_id=1') == 12000 ]]
php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$note = Illuminate\Support\Facades\DB::table("projects")->where("id", 1)->value("admin_notes");
if (Illuminate\Support\Facades\Crypt::decryptString($note) !== "private rehearsal note") exit(1);
'
gzip -dc "$backup" | sql shoreline_restore
[[ $(sql shoreline_restore -e 'SELECT estimate_id FROM projects WHERE id=1') == 1 ]]
[[ $(sql shoreline_restore -e 'SELECT status FROM estimates WHERE id=1') == accepted ]]
[[ $(sql shoreline_restore -e 'SELECT admin_notes FROM projects WHERE id=1') == 'private rehearsal note' ]]
[[ $(sql shoreline_restore -e 'SELECT amount_cents FROM payments WHERE project_id=1') == 12000 ]]
echo "Verified project ownership, note migration and restoration of the earlier database."
