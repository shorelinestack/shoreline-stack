import test from 'node:test'
import assert from 'node:assert/strict'
import {randomUUID} from 'node:crypto'
import { Client } from '@modelcontextprotocol/sdk/client/index.js'
import { InMemoryTransport } from '@modelcontextprotocol/sdk/inMemory.js'
import { createServer } from './adapter.mjs'

const token = 'mock-bearer-only'
const service = {id:3, code:'HOUR', name:'Programming', unit:'hour', rate_cents:5000}
const project = {id:4, title:'Catalog import', remaining_cents:24000}
const payload = {project_id:4, request_id:randomUUID(), label:'Review', lines:[{service_id:3,quantity:2,rate:'50.00'}]}
const draft = {id:1, project_id:4, label:'Review', version:1, amount_cents:10000,
  lines:[{...service, service_id:3, quantity:2, subtotal_cents:10000}]}

const warrantyData = {...draft, recorded_at:null, amount_cents:0,
  lines:[{...draft.lines[0], quantity:1.25, warranty:true, value_cents:6250, subtotal_cents:0}]}

async function setup(t) {
  const calls=[]
  const server=createServer(token, async (url,options)=>{
    calls.push({url, options})
    const path=new URL(url).pathname.split('/').pop()
    if (path==='2') return new Response(token,{status:409})
    if (path==='6') return options.method==='PATCH' ? new Response('',{status:409})
      : Response.json({data:{...warrantyData,id:6,recorded_at:'2027-02-04T12:00:00Z'}})
    if (options.body && JSON.parse(options.body).lines?.[0].warranty) return Response.json({data:warrantyData})
    if (options.body && JSON.parse(options.body).credit_amount) {
      const body=JSON.parse(options.body)
      const credit_cents=Math.round(Number(body.credit_amount)*100)
      return Response.json({data:{...draft, credit_cents, credit_label:body.credit_label ?? null,
        gross_cents:10000, warranty_cents:0, amount_cents:10000-credit_cents}})
    }
    if (path==='5') throw Error(token)
    if (path==='services') return Response.json({data:[{...service,tax_note:'internal'}]})
    if (path==='4') return Response.json({data:project})
    if (url.includes('?')) return Response.json({data:[draft]})
    return Response.json({data:{...draft, invoice_url:'private', source:token}}, {status:options.method==='POST'?201:200})
  })
  const [a,b]=InMemoryTransport.createLinkedPair()
  const client=new Client({name:'mock',version:'1'})
  await server.connect(a)
  await client.connect(b)
  t.after(async()=>{await client.close(); await server.close()})
  return {client,calls,call:(name,args)=>client.callTool({name,arguments:args})}
}

test('tools stay on loopback and expose only the draft surface', async t=>{
  const {client,calls,call}=await setup(t)
  const cases=[
    ['list_services',{},'/services'],
    ['get_project',{project_id:4},'/projects/4'],
    ['list_invoice_drafts',{project_id:4},'/invoice-drafts?project_id=4'],
    ['get_invoice_draft',{id:1},'/invoice-drafts/1'],
    ['create_invoice_draft',payload,'/invoice-drafts','POST',payload],
    ['update_invoice_draft',{id:1,version:1,label:'Revised'},'/invoice-drafts/1','PATCH',{version:1,label:'Revised'}],
  ]
  assert.deepEqual((await client.listTools()).tools.map(tool=>tool.name).sort(), cases.map(c=>c[0]).sort())
  for (const [name,args,path,method='GET',body] of cases) {
    const answer=await call(name,args)
    assert.equal(answer.isError,false, JSON.stringify(answer))
    assert.doesNotMatch(answer.content[0].text,/internal|mock-bearer-only|private/)
    const {url,options}=calls.at(-1)
    assert.equal(url,'http://127.0.0.1:8190/api/v1'+path)
    assert.equal(options.redirect,'error')
    assert.equal(options.headers.Authorization,'Bearer '+token)
    assert.equal(options.method,method)
    assert.deepEqual(options.body && JSON.parse(options.body),body)
  }
})
test('reject missing token, invalid lines, extra fields and no-op updates before any I/O', async t=>{
  assert.throws(()=>createServer(''))
  const {call,calls}=await setup(t)
  for(const change of [{invoice_url:'https://example.org'}, {lines:[]}, {lines:[{...payload.lines[0],rate:'0.0001'}]}, {lines:Array(26).fill(payload.lines[0])}]) {
    assert.equal((await call('create_invoice_draft',{...payload,...change})).isError,true)
  }
  assert.equal((await call('update_invoice_draft',{id:1,version:1})).isError,true)
  assert.equal(calls.length,0)
})
test('stale edits and network errors are reported without sensitive data or retries',async t=>{
  const {call,calls}=await setup(t)
  for(const id of [2,5]) {
    const response=await call('update_invoice_draft',{id,version:1,label:'Revised'})
    assert.equal(response.isError,true)
    assert.doesNotMatch(JSON.stringify(response), /mock-bearer-only/)
    if (id===2) assert.match(response.content[0].text,/Conflict/)
  }
  assert.equal(calls.length,2)
})

test('stdio starts without network calls and refuses missing credentials',async t=>{
  const {spawnSync}=await import('node:child_process')
  const {StdioClientTransport}=await import('@modelcontextprotocol/sdk/client/stdio.js')
  const run=spawnSync(process.execPath,['server.mjs'],{env:{...process.env,SHORELINE_DRAFT_TOKEN:''},timeout:5000})
  assert.equal(run.status,1)
  assert.equal(run.stdout.length,0)
  const transport=new StdioClientTransport({command:process.execPath,args:['server.mjs'],env:{SHORELINE_DRAFT_TOKEN:token}})
  const client=new Client({name:'stdio-test',version:'1'})
  t.after(()=>client.close())
  await client.connect(transport)
  const {tools}=await client.listTools()
  assert.equal(tools.length,6)
  assert.equal(tools.find(t=>t.name==='update_invoice_draft').inputSchema.properties.version.type,'integer')
})

test('warranty retains standard value and fractional hours, with zero due', async t=>{
  const {call,calls}=await setup(t)
  const lines=[{...payload.lines[0],quantity:1.25,warranty:true}]
  for (const [tool,input] of [
    ['create_invoice_draft',{...payload,lines}],
    ['update_invoice_draft',{id:1,version:1,lines}],
  ]) {
    const response=await call(tool,input)
    assert.equal(response.isError,false)
    assert.deepEqual(JSON.parse(calls.at(-1).options.body).lines,lines)
    const data=JSON.parse(response.content[0].text)
    assert.equal(data.amount_cents,0)
    assert.equal(data.recorded_at,null)
    assert.deepEqual(data.lines[0],{
      service_id:3,name:service.name,code:'HOUR',unit:'hour',quantity:1.25,
      rate_cents:5000,warranty:true,value_cents:6250,subtotal_cents:0,
    })
  }
  const recorded=await call('get_invoice_draft',{id:6})
  assert.equal(JSON.parse(recorded.content[0].text).recorded_at,'2027-02-04T12:00:00Z')
  const conflict=await call('update_invoice_draft',{id:6,version:1,lines})
  assert.equal(conflict.isError,true)
  assert.match(conflict.content[0].text,/cannot be edited/)
})
test('quantity and warranty input boundaries are validated before sending', async t=>{
  const {call,calls}=await setup(t)
  const submit=changes=>call('create_invoice_draft',{...payload,lines:[{...payload.lines[0],...changes}]})
  for (const invalid of [{quantity:0},{quantity:0.001},{quantity:1.234},{quantity:999.01},{warranty:'true'},{warranty:true,rate:'0'}]) {
    assert.equal((await submit(invalid)).isError,true)
  }
  assert.equal(calls.length,0)
  for (const quantity of [0.01,0.29,9.99,999]) {
    assert.equal((await submit({quantity,warranty:false})).isError,false)
  }
})

test('credit can be created, changed and cleared while preserving gross and net amounts', async t=>{
  const {call,calls}=await setup(t)
  for(const invalid of [{credit_amount:'1.00'},{credit_amount:'1',credit_label:' '},{credit_amount:'-1'},{credit_amount:'0.001'},{credit_amount:'1',credit_label:'x'.repeat(101)}]) {
    assert.equal((await call('create_invoice_draft',{...payload,...invalid})).isError,true)
    assert.equal((await call('update_invoice_draft',{id:1,version:1,...invalid})).isError,true)
  }
  assert.equal(calls.length,0)
  for (const [tool,input,expected] of [
    ['create_invoice_draft',{...payload,credit_amount:'100.00',credit_label:'Courtesy'},10000],
    ['update_invoice_draft',{id:1,version:1,credit_amount:'12.34',credit_label:'Loyalty'},1234],
    ['update_invoice_draft',{id:1,version:2,credit_amount:'0'},0],
  ]) {
    const response=await call(tool,input)
    assert.equal(response.isError,false)
    const sent=JSON.parse(calls.at(-1).options.body)
    assert.equal(sent.credit_amount,input.credit_amount)
    assert.equal(sent.credit_label,input.credit_label)
    const data=JSON.parse(response.content[0].text)
    assert.equal(data.gross_cents,10000)
    assert.equal(data.warranty_cents,0)
    assert.equal(data.credit_cents,expected)
    assert.equal(data.credit_label,input.credit_label ?? null)
    assert.equal(data.amount_cents,10000-expected)
  }
})
