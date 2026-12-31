import {spawn} from 'node:child_process'
import {existsSync, mkdirSync, writeFileSync, rmSync} from 'node:fs'
const exe = 'private/mailpit/mailpit.exe'
const flag = 'private/local-staging/mailpit.enabled'
if (!existsSync(exe)) throw Error('Install Mailpit in private/mailpit first.')
mkdirSync('private/local-staging',{recursive:true})
const env = Object.fromEntries(Object.entries(process.env).filter(([k])=>!/^MP_/i.test(k)))
const proc = spawn(exe,['--listen','127.0.0.1:8025','--smtp','127.0.0.1:1025','--disable-version-check'],{env,stdio:'inherit'})
let ready = false
proc.on('exit', code=>{
  if (ready) rmSync(flag,{force:true})
  process.exit(code ?? 1)
})
for (const signal of ['SIGINT','SIGTERM']) process.on(signal,()=>proc.kill())
for (let n=0;n<40;n++) {
  await new Promise(resolve=>setTimeout(resolve,250))
  try {
    if (!(await fetch('http://127.0.0.1:8025/readyz',{signal:AbortSignal.timeout(500)})).ok) continue
    writeFileSync(flag,'local only')
    ready = true
    console.log('Preview inbox at http://127.0.0.1:8025/')
    break
  } catch {}
}
if (!ready) proc.kill()
