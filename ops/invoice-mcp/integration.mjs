import {createHash, randomBytes, randomUUID} from 'node:crypto'
import {mkdtempSync,writeFileSync,rmSync,mkdirSync} from 'node:fs'
import {resolve} from 'node:path'
import {spawn,execFileSync} from 'node:child_process'
import {once} from 'node:events'
import {setTimeout as wait} from 'node:timers/promises'
import assert from 'node:assert/strict'
import {Client} from '@modelcontextprotocol/sdk/client/index.js'
import {InMemoryTransport} from '@modelcontextprotocol/sdk/inMemory.js'
import {createServer} from './adapter.mjs'

// Run from the repository root. Only the test transport targets the isolated PHP server.
const token = randomBytes(32).toString('hex')
mkdirSync('private',{recursive:true})
const dir = mkdtempSync(resolve('private/mcp-test-'))
const db = resolve(dir,'test.sqlite')
writeFileSync(db,'')
const env = {...process.env,APP_ENV:'browser', APP_DEBUG:'false',MAIL_MAILER:'array',
  APP_KEY:'base64:'+randomBytes(32).toString('base64'),APP_CONFIG_CACHE:resolve(dir,'config.php'),
  DB_CONNECTION:'sqlite',DB_DATABASE:db,DB_URL:'',QUEUE_CONNECTION:'sync',CACHE_STORE:'database',
  SESSION_DRIVER:'array',INVOICE_DRAFT_TOKEN_HASH:createHash('sha256').update(token).digest('hex')}
const flags = execFileSync('php',['-r','echo (int)extension_loaded("pdo_sqlite");']).toString()==='1'?[]:['-d','extension=pdo_sqlite']
let php
try {
  const fixture=execFileSync('php',[...flags,'-r',String.raw`
    require 'tests/Browser/seed.php';
    $user=App\Models\User::factory()->create();
    $project=App\Models\Project::create(['user_id'=>$user->id,'title'=>'Demo project']);
    $estimate=$project->estimates()->create(['user_id'=>$user->id,'title'=>'Demo project','scope'=>'Demo',
      'amount_cents'=>50000,'due_date'=>'2035-01-01','terms'=>'On delivery']);
    $estimate->forceFill(['status'=>'converted','decided_at'=>now()])->save();
    echo json_encode(['project_id'=>$project->id,'estimate_id'=>$estimate->id], JSON_THROW_ON_ERROR);
  `],{env})
  const base='http://127.0.0.1:8193'
  php=spawn('php',[...flags,'-S','127.0.0.1:8193',resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],{env,cwd:'public',stdio:'ignore'})
  for(let n=0;n<40;n++){
    await wait(100)
    if(php.exitCode!==null) throw Error('Test server could not bind')
    if(await fetch(base+'/up').then(r=>r.ok).catch(()=>false)) break
  }
  assert.equal(php.exitCode,null)
  const server=createServer(token,(url,opts)=>fetch(url.replace('http://127.0.0.1:8190',base),opts))
  const [a,b]=InMemoryTransport.createLinkedPair()
  const client=new Client({name:'integration',version:'1'})
  await server.connect(a)
  await client.connect(b)
  const call=async(name,args)=>{
    const r=await client.callTool({name,arguments:args})
    if(r.isError) throw Error(name+' '+r.content[0].text)
    return JSON.parse(r.content[0].text)
  }
  const {project_id,estimate_id}=JSON.parse(fixture.toString())
  const service=(await call('list_services',{})).find(s=>s.code==='DEV-HOUR')
  const project=await call('get_project',{project_id})
  assert.deepEqual(project.estimates.map(e=>e.id),[estimate_id])
  assert.equal(project.remaining_cents,50000)
  const payload={project_id,estimate_id,request_id:randomUUID(),label:'First milestone',lines:[{service_id:service.id,rate:'50.00',quantity:3}]}
  const {id,version,amount_cents}=await call('create_invoice_draft',payload)
  assert.equal(amount_cents,15000)
  assert.equal((await call('get_invoice_draft',{id})).estimate_id,estimate_id)
  assert.equal((await call('create_invoice_draft',payload)).id,id)
  assert.equal((await call('list_invoice_drafts',{project_id})).length,1)
  await call('update_invoice_draft',{id,version,label:'Revised milestone'})
  await assert.rejects(call('update_invoice_draft',{id,version,label:'Stale edit'}),/Conflict/)
  assert.equal((await call('get_invoice_draft',{id})).label,'Revised milestone')
  assert.equal((await call('get_project',{project_id})).remaining_cents,50000)
  await client.close()
  await server.close()
  console.log('All six tools passed against isolated Laravel, including duplicate and stale edits.')
} finally {
  if(php && php.exitCode===null){const done=once(php,'exit'); php.kill(); await done}
  rmSync(dir,{recursive:true,force:true,maxRetries:3})
}
