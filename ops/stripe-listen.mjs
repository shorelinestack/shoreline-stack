import {readFileSync, writeFileSync, existsSync} from 'node:fs'
import {spawn, spawnSync} from 'node:child_process'
import {createInterface} from 'node:readline'
import {parseEnv} from 'node:util'

const file = '.env.staging'
const raw = readFileSync(file, 'utf8')
const settings = parseEnv(raw)
if (settings.STRIPE_MODE !== 'test' || !settings.STRIPE_SECRET?.startsWith('sk_test_')) throw Error('Staging test key required')
const cli = existsSync('private/stripe/stripe.exe') ? 'private/stripe/stripe.exe' : 'stripe'
const env = {...process.env, STRIPE_API_KEY:settings.STRIPE_SECRET}
const args = ['listen','--skip-update','--events','invoice.paid']
const result = spawnSync(cli,[...args,'--print-secret'],{env, encoding:'utf8', timeout:20000})
const secret = result.stdout?.trim()
if (result.status !== 0 || !/^whsec_[\w]+$/.test(secret)) throw Error('Stripe CLI could not obtain the staging signing secret. Check the CLI installation, connection and test key.')
if (settings.STRIPE_WEBHOOK_SECRET && settings.STRIPE_WEBHOOK_SECRET !== secret) {
  throw Error('Existing signing secret differs. Resolve it in .env.staging before starting the local listener.')
}
if (!settings.STRIPE_WEBHOOK_SECRET) {
  const field = 'STRIPE_WEBHOOK_SECRET='+secret
  writeFileSync(file, /^STRIPE_WEBHOOK_SECRET=.*$/m.test(raw) ? raw.replace(/^STRIPE_WEBHOOK_SECRET=.*$/m,field) : raw+'\n'+field+'\n')
}
const prune = () => spawn(process.execPath,['ops/staging.mjs','--prune-webhooks'],{stdio:'inherit'})
prune()
setInterval(prune, 86400000).unref()
const child = spawn(cli,[...args,'--forward-to','http://127.0.0.1:8190/api/stripe/webhook'],{env,stdio:['ignore','pipe','pipe']})
for(const input of [child.stdout,child.stderr]) {
  createInterface({input}).on('line',line=>console.log(line.replace(/(?:whsec|sk_test|rk_test)_[\w]+/g,'[redacted]')))
}
child.on('exit', code=>{process.exitCode=code??1})
