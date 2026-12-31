import { spawnSync } from 'node:child_process'

const flags = spawnSync('php', ['-r', 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);']).status === 0
  ? [] : ['-d', 'extension=pdo_sqlite']
const result = spawnSync('php', [...flags, 'vendor/bin/phpunit', ...process.argv.slice(2)], {
  stdio: 'inherit',
  env: { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', MAIL_MAILER: 'array' }
})
process.exitCode = result.status ?? 1
