import { spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, writeFileSync } from 'node:fs'
import { randomBytes } from 'node:crypto'
import { resolve } from 'node:path'

const dir = resolve('private/local-staging')
mkdirSync(dir, { recursive: true })
const db = resolve(dir, 'preview.sqlite')
if (!existsSync(db)) writeFileSync(db, '', { flag: 'wx' })
if (!existsSync('.env.staging')) {
  writeFileSync('.env.staging', 'APP_KEY=base64:' + randomBytes(32).toString('base64') + '\n', {flag:'wx', mode:0o600})
}
if (existsSync('public/hot')) throw Error('Stop the Vite development server first.')
const env = {
  ...process.env, APP_ENV:'staging', APP_NAME:'Shoreline Stack', APP_DEBUG:'false',
  APP_URL:'http://127.0.0.1:8190', APP_CONFIG_CACHE:resolve(dir,'config.php'),
  DB_CONNECTION:'sqlite', DB_DATABASE:db, DB_URL:'', SESSION_DRIVER:'database',
  SESSION_DOMAIN:'null', SESSION_COOKIE:'shoreline_preview', SESSION_SECURE_COOKIE:'false', CACHE_STORE:'database',
  MAIL_MAILER:'array', QUEUE_CONNECTION:'sync', LOG_CHANNEL:'single'
}
function run(cmd,args,cwd='.') {
  const result = spawnSync(cmd,args,{cwd,env,stdio:'inherit'})
  if (result.error) throw result.error
  if (result.status !== 0) process.exit(result.status ?? 1)
}
const php = spawnSync('php',['-r','exit(extension_loaded("pdo_sqlite") ? 0 : 1);']).status === 0
  ? [] : ['-d','extension=pdo_sqlite']
run('php',[...php,'-r',`require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
if (!$app->environment('staging') || config('database.default') !== 'sqlite' ||
    config('database.connections.sqlite.database') !== getenv('DB_DATABASE') ||
    config('database.connections.sqlite.url') || config('mail.default') !== 'array' ||
    !config('app.key')) throw new RuntimeException('Preview settings failed validation');`])
if (process.argv.includes('--prune-webhooks')) {
  run('php',[...php,'artisan','webhooks:prune'])
  process.exit(0)
}
run('php',[...php,'artisan','migrate','--no-interaction'])
if (process.argv.includes('--migrate-only')) process.exit(0)
if (process.argv.includes('--seed-preview')) {
  run('php',[...php,'ops/seed-preview.php'])
  process.exit(0)
}
if (process.argv.includes('--admin') || process.argv.includes('--admin-only')) {
  // Keep the local preview identity separate from real users, with no public seed route.
  run('php',[...php,'-r',`require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
if (!$app->environment('staging') || config('database.default') !== 'sqlite' ||
    realpath(config('database.connections.sqlite.database')) !== realpath('private/local-staging/preview.sqlite') ||
    config('database.connections.sqlite.url')) exit(1);
$admin=App\\Models\\User::firstOrNew(['email'=>'preview-admin@example.test']);
if ($admin->exists && !$admin->is_admin) exit(1);
$password=bin2hex(random_bytes(14));
$admin->forceFill(['name'=>'Preview Admin','password'=>$password,'is_admin'=>true,'email_verified_at'=>now()])->save();
echo "Preview only: ".$admin->email." / ".$password.PHP_EOL;`])
  if (process.argv.includes('--admin-only')) process.exit(0)
}
run(process.execPath,['node_modules/vite/bin/vite.js','build'])
run('php',[...php,'-S','127.0.0.1:8190',resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],'public')
