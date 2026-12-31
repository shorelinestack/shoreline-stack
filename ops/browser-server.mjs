import { spawnSync, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { existsSync, mkdirSync, mkdtempSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'

if (existsSync('public/hot')) throw new Error('Stop Vite before running the browser suite.')
mkdirSync('private', {recursive:true})
const dir = mkdtempSync(resolve('private/server-'))
const database = resolve(dir, 'test.sqlite')
writeFileSync(database, '', { flag: 'wx' })
const env = {
  ...process.env, APP_ENV: 'browser', APP_NAME: 'Shoreline Stack',
  APP_KEY: 'base64:' + randomBytes(32).toString('base64'), APP_DEBUG:'false',
  APP_URL: 'http://127.0.0.1:8191', APP_CONFIG_CACHE: resolve(dir,'config.php'),
  DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '', BCRYPT_ROUNDS:'4',
  CACHE_STORE: 'database', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array',
  SESSION_DRIVER: 'database', SESSION_COOKIE:'shoreline_browser', SESSION_SECURE_COOKIE:'false',
  SESSION_DOMAIN:'null', SESSION_CONNECTION:'sqlite', LOG_CHANNEL:'single'
}
const flags = spawnSync('php',['-r','exit(extension_loaded("pdo_sqlite") ? 0 : 1);']).status === 0
  ? [] : ['-d','extension=pdo_sqlite']
const seed = spawnSync('php',[...flags,'tests/Browser/seed.php'],{env,stdio:'inherit'})
if (seed.status !== 0) process.exit(1)
const server = spawn('php',[...flags,'-S','127.0.0.1:8191',resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],{cwd:'public',env,stdio:'inherit'})
server.on('exit', code => { process.exitCode = code ?? 1 })
