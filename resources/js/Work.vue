<script setup>
import {copyDiscounts} from './discounts'
import EstimateResponse from './EstimateResponse.vue'
import RecordTable from './RecordTable.vue'
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { ArrowUpRight, BriefcaseBusiness, CalendarDays, Check, FileText, ReceiptText } from 'lucide-vue-next'

import StripePreview from './StripePreview.vue'
import SensitiveData from './SensitiveData.vue'
import ProjectCollaboration from './ProjectCollaboration.vue'
import ServiceLines from './ServiceLines.vue'
import EstimateVersions from './EstimateVersions.vue'
import DocumentActivity from './DocumentActivity.vue'
import EstimateSummary from './EstimateSummary.vue'
import CustomerInvoice from './CustomerInvoice.vue'
import ServiceBreakdown from './ServiceBreakdown.vue'

const props = defineProps(['projectInquiries','stripeSandbox','isAdmin', 'customers', 'customer', 'inquiry', 'estimates', 'projects', 'statuses', 'notice', 'catalog', 'drafts', 'warrantyInvoices'])
const page = usePage()
const views = {dashboard:'Dashboard',payments:'Payments',estimates:'Estimates', projects:'Projects', invoices:'Invoices'}
const view = computed(() => {
  const tab = new URL(page.url, location.origin).searchParams.get('view')
  return !props.isAdmin && Object.hasOwn(views, tab) ? tab : null
})
const tabs = {overview:'Overview', 'work-order':'Work Order', milestones:'Milestones', communication:'Communication', inquiries:'Inquiries', estimates:'Estimates', invoices:'Invoices'}
const query = new URL(page.url,location.origin).searchParams
const initialTab = query.get('tab') ?? query.get('view')
const tab = ref(query.has('draft') ? 'invoices' : Object.hasOwn(tabs,initialTab) && (props.isAdmin || initialTab!=='inquiries') ? initialTab : 'overview')
const active = computed(()=> focused.value || props.isAdmin ? tab.value : view.value ?? tab.value)
const title = computed(() => focused.value ? project.value.title : views[view.value] ?? 'Projects')
const listing = computed(()=>!focused.value)
const params = computed(()=>new URL(page.url,location.origin).searchParams)
const detail = computed(()=>params.value.get('detail'))
const section = computed(()=>focused.value ? active.value : view.value || 'projects')
const source = computed(()=>params.value.get('from')==='payments'?'payments':section.value)
const listUrl = computed(()=>props.isAdmin?'/admin/'+source.value:'/work?view='+source.value+(params.value.has('within')?'&project='+project.value.id:''))
const projectUrl = computed(()=>'/work?project='+project.value?.id+(props.isAdmin?'&customer='+props.customer?.id:''))
const estimateUrl = id=>projectUrl.value+'&view=estimates&tab=estimates&detail=estimate-'+id
const summary = computed(()=>{
  const payments=props.projects.flatMap(p=>p.payments)
  return [
    ['projects','Active projects',props.projects.filter(p=>!['completed','cancelled'].includes(p.status)).length],
    ['estimates','Estimates to review',props.estimates.filter(e=>e.status==='pending').length],
    ['invoices','Balance due',money(total(payments.filter(p=>!p.paid_at)))],
    ['payments','Paid to date',money(total(payments.filter(p=>p.paid_at)))]
  ]
})
const recordRows = computed(()=>{
  const rows = []
  if (!focused.value && section.value==='estimates') {
    for(const e of props.estimates.filter(e=>!e.project_id))
      rows.push({href:'/work/estimates/'+e.id,note:'Estimate #'+e.id+' · v'+e.current_version,cells:[e.title,'—',statusText(e.status),date(e.due_date),money(e.amount_cents)],sort:e.created_at})
  }
  for (const p of props.projects) {
    const base = '/work?view='+section.value+'&project='+p.id+(props.isAdmin?'&customer='+props.customer.id:'')+(focused.value?'&within=1':'')+'&detail='
    if(section.value==='payments') {
      for(const i of p.payments.filter(i=>i.paid_at)) {
        const ref=reference('INV',i.id)
        rows.push({href:'/work?view=invoices&project='+p.id+'&from=payments&detail='+ref,note:i.label,cells:[ref,p.title,'Paid',date(i.paid_at),money(i.amount_cents)],sort:i.paid_at})
      }
    } else if (section.value==='projects') {
      rows.push({href:'/work?project='+p.id+(props.isAdmin?'&customer='+props.customer.id:''),cells:[p.title,statusText(p.status),p.start_date?date(p.start_date):'—',money(total(p.payments.filter(i=>!i.paid_at)))]})
    } else if(section.value==='estimates') {
      for(const e of props.estimates.filter(e=>e.project_id===p.id))
        rows.push({href:base+'estimate-'+e.id,note:'Estimate #'+e.id+' · v'+e.current_version,cells:[e.title,p.title,statusText(e.status),date(e.due_date),money(e.amount_cents)],sort:e.created_at})
    } else {
      for(const i of [...p.payments,...(props.warrantyInvoices??[]).filter(i=>i.project_id===p.id)]) {
        const ref=reference(i.recorded_at?'NC':'INV',i.id)
        const issued=i.recorded_at||i.created_at
        rows.push({href:base+ref,note:i.label,cells:[ref,p.title,i.recorded_at?'No charge':i.paid_at?'Paid':'Unpaid',issued?date(issued):'—',money(i.amount_cents)],sort:issued})
      }
    }
  }
  return rows.sort((a,b)=>String(b.sort).localeCompare(String(a.sort)))
})
const columns = {payments:['Receipt','Project','Status','Paid on','Amount'],projects:['Project','Status','Start date','Unpaid'],estimates:['Estimate','Project','Status','Target','Before tax'],invoices:['Invoice','Project','Status','Issued','Total']}
const showTable = computed(()=>listing.value || (!props.isAdmin && ['estimates','invoices'].includes(active.value) && !detail.value))
const matches = (key)=>!detail.value || detail.value===key
const shownHistory = computed(()=>history.value.filter(e=>matches('estimate-'+e.id)))
const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
const money = cents => usd.format(cents / 100)
const date = value => new Date(value.slice(0, 10) + 'T12:00:00').toLocaleDateString('en-US', { dateStyle: 'medium' })
const taskLabels = {pending:'Pending', in_progress:'In progress', in_review:'In review', completed:'Completed'}
const taskChange = useForm({status:'',previous:''})
const savingTask = ref(null)
function setProgress(task, select) {
  const status = select.value
  select.value = task.status
  if (taskChange.processing || status===task.status) return
  savingTask.value = task.id
  taskChange.clearErrors()
  taskChange.previous = task.status
  taskChange.status = status
  taskChange.patch('/work/projects/'+task.project_id+'/tasks/'+task.id,{preserveScroll:true})
}
const statusText = value => value==='needs_revision'?'Changes requested':value.replaceAll('_', ' ')
const selected = ref(Number(query.get('project')) || null)
const project = computed(() => props.projects.find(p => p.id === selected.value) ?? props.projects[0])
const focused = computed(()=>!!project.value && new URL(page.url,location.origin).searchParams.has('project'))
const openEstimates = computed(() => props.estimates.filter(e => e.status === 'pending' && e.project_id === project.value?.id))
const history = computed(() => props.estimates.filter(e => e.project_id === project.value?.id && e.status !== 'pending'))
const accepted = computed(() => history.value.filter(e => e.status === 'converted'))
const target = computed(() => accepted.value.map(e => e.due_date).sort().at(-1))
const projectName = id => props.projects.find(p => p.id === id)?.title
function chooseProject(id) {
  selected.value = id
}
const total = list => list.reduce((sum, entry) => sum + Number(entry.amount_cents), 0)
const invoices = computed(() => project.value?.payments ?? [])
const recorded = computed(() => (props.warrantyInvoices ?? []).filter(item => item.project_id === project.value?.id))
const customerInvoices = computed(() => [...invoices.value,...recorded.value]
  .map(item=>({...item,reference:reference(item.recorded_at?'NC':'INV',item.id)}))
  .filter(item=>matches(item.reference)))
const outstanding = computed(() => total(invoices.value.filter(item => !item.paid_at)))
const unbilled = computed(() => total(accepted.value) - total(invoices.value) + invoices.value.reduce((sum,i)=>sum+Number(i.tax_cents ?? 0),0))
const customerLink = id => router.get('/work', id ? { customer: id } : {})
// Keep separate drafts so switching projects never transfers an invoice or message.
const localForms = new Map()
const draft = computed(() => {
  const { id, status } = project.value
  if (!localForms.has(id)) localForms.set(id, {
    generation: reactive({open:false, ids:[], chosen:[], deposit:false, percent:30}),
    editing: reactive({ id: null, version: null, baseline: '' }),
    details: useForm({start_date: project.value.start_date ?? ''}),
    update: useForm({ status, billing_final:false, body: '', request_id: crypto.randomUUID() }),
    invoice: useForm({ estimate_id:null, tax_amount:'', tax_basis:'', tax_treatment:'', tax_jurisdiction:'', tax_confirmed:false, label: '', amount: '', credit_label:'', credit_amount:'', lines: [], invoice_url: '', request_id: crypto.randomUUID() })
  })
  return localForms.get(id)
})
const cancellation = useForm({version:null})
function cancelDraft(item) {
  if (!window.confirm('Cancel this private draft? It will be removed from the active list.')) return
  const state = draft.value
  cancellation.version = item.version
  cancellation.post('/admin/invoice-drafts/'+item.id+'/cancel',{
    preserveScroll:true, onSuccess:()=>{if (state.editing.id === item.id) clearInvoice(state)}
  })
}
const reference = (type,id) => 'SS-'+type+'-'+String(id).padStart(6,'0')
const savedDrafts = computed(() => (props.drafts ?? []).filter(item => item.project_id === project.value?.id && (!item.status || item.status === 'draft')))
const completionBlock = computed(() => {
  if (project.value?.status === 'completed') return ''
  if (outstanding.value > 0) return 'Awaiting payment of '+money(outstanding.value)+'.'
  if (savedDrafts.value.length) return 'Finish or cancel the remaining invoice drafts before completing this project.'
  if (!invoices.value.length && !recorded.value.length) return 'A paid or recorded no-charge invoice is required to complete this project.'
  return ''
})
const canInvoice = computed(() => !detail.value && props.isAdmin && props.customer?.is_active && !['completed','cancelled'].includes(project.value?.status))
const noCharge = computed(() => draft.value.invoice.lines.length > 0 && draft.value.invoice.amount === '0.00')
const fingerprint = form => JSON.stringify([form.estimate_id, form.label, form.lines, form.credit_label, form.credit_amount])
const changed = computed(() => draft.value.editing.id && fingerprint(draft.value.invoice) !== draft.value.editing.baseline)
const stale = computed(() => {
  const { id, version } = draft.value.editing
  return id && !savedDrafts.value.some(item => item.id === id && item.version === version)
})
function clearInvoice(state) {
  state.generation.open = false
  state.generation.deposit = false
  state.generation.ids = []
  state.invoice.reset().clearErrors()
  state.invoice.request_id = crypto.randomUUID()
  Object.assign(state.editing, { id: null, version: null, baseline: '' })
}
function openDraft(item = null) {
  const state = draft.value
  const { invoice, editing } = state
  if (invoice.processing) return
  const dirty = (editing.id ? changed.value : invoice.label || invoice.amount || invoice.lines.length)
    || invoice.invoice_url || invoice.tax_amount || invoice.tax_basis || invoice.tax_treatment || invoice.tax_jurisdiction || invoice.tax_confirmed
  if (dirty && !window.confirm('Discard the current invoice edits and tax review?')) return
  clearInvoice(state)
  if (!item) return
  state.generation.open = true
  state.generation.ids = [...new Set(item.lines.map(line=>line.estimate_id).filter(Boolean))]
  invoice.estimate_id = item.estimate_id ?? null
  invoice.label = item.label
  invoice.credit_label = item.credit_label ?? ''
  invoice.credit_amount = item.credit_cents ? (item.credit_cents/100).toFixed(2) : ''
  invoice.lines = item.lines.map(line => ({
    ...(line.estimate_id ? {estimate_id:line.estimate_id} : {}),
    ...copyDiscounts(line),service_id: Number(line.service_id), quantity: Number(line.quantity),
    rate: (line.rate_cents / 100).toFixed(2), description: line.description ?? '', warranty: Boolean(line.warranty)
  }))
  invoice.amount = (item.amount_cents / 100).toFixed(2)
  Object.assign(editing, { id: item.id, version: item.version, baseline: fingerprint(invoice) })
}
const review = ref(null)
const paymentForm = ref(null)
function estimateBalance(offer) {
  let balance = offer.amount_cents
  for (const invoice of invoices.value) {
    let net = invoice.amount_cents - (invoice.tax_cents ?? 0)
    if (invoice.estimate_id === offer.id) balance -= net
    else if (!invoice.estimate_id) for (const line of invoice.lines ?? []) {
      const amount = Math.min(net, line.subtotal_cents)
      if (line.estimate_id === offer.id) balance -= amount
      net -= amount
    }
  }
  return balance
}
const billable = computed(()=>accepted.value.filter(e=>estimateBalance(e)>0))
const picks = computed(()=>billable.value.length===1 ? billable.value : billable.value.filter(e=>draft.value.generation.chosen.includes(e.id)))
const pickedTotal = computed(()=>picks.value.reduce((sum,e)=>sum+estimateBalance(e),0))
const sources = computed(()=>accepted.value.filter(e=>draft.value.generation.ids.includes(e.id)))
const invoiceCatalog = computed(()=>{
  if (!sources.value.length) return props.catalog
  const items = new Map(props.catalog.map(s=>[s.id,s]))
  items.set(0,{id:0,code:'FIXED',name:'Estimate balance',unit:'fixed'})
  for (const e of sources.value) for (const line of e.lines ?? []) {
    if (!items.has(line.service_id)) items.set(line.service_id,{...line,id:line.service_id})
  }
  return [...items.values()]
})
const depositEligible = computed(()=>picks.value.length>0 && picks.value.every(e=>estimateBalance(e)===e.amount_cents) && pickedTotal.value<=unbilled.value)
const depositMode = computed(()=>depositEligible.value && draft.value.generation.deposit)
const depositParts = computed(()=>{
  const percent = draft.value.generation.percent
  if (!depositMode.value || !Number.isInteger(percent) || percent<1 || percent>99) return []
  // Round the cumulative share so the parts add up to the rounded invoice total.
  let subtotal=0, allocated=0
  return picks.value.map(e=>{
    subtotal+=estimateBalance(e)
    const target=Math.round(subtotal*percent/100)
    const cents=target-allocated
    allocated=target
    return cents
  })
})
const invalidDeposit = computed(()=>depositMode.value && (!depositParts.value.length ||
  depositParts.value.some((part,i)=>part<1 || part>=estimateBalance(picks.value[i]))))
const generatedTotal = computed(()=>depositMode.value ? depositParts.value.reduce((a,b)=>a+b,0) : pickedTotal.value)
const generatedLines = computed(()=>picks.value.flatMap((e,index)=>{
  if (depositMode.value) return invalidDeposit.value ? [] : [{
    estimate_id:e.id,service_id:0,quantity:1,rate:(depositParts.value[index]/100).toFixed(2),
    description:draft.value.generation.percent+'% deposit · '+e.title,warranty:false
  }]
  const balance = estimateBalance(e)
  // Preserve the delivery snapshot only for full invoices. Never re-bill tasks after a deposit.
  const tasks = project.value.tasks.filter(task=>task.estimate_id===e.id)
  if (balance===e.amount_cents && tasks.length===(e.lines?.length || 1) &&
      total(tasks)===balance && tasks.every(task=>task.billing)) {
    return tasks.map(task=>({
      ...copyDiscounts(task.billing,true),estimate_id:e.id, service_id:task.billing.service_id, quantity:Number(task.billing.quantity),
      rate:(task.billing.rate_cents/100).toFixed(2),
      description:Array.from(task.description ?? '').slice(0,250).join(''), warranty:false
    }))
  }
  // Older conversions can lack a complete task snapshot. Use the approved estimate in that case.
  if (!e.lines?.length || balance!==e.amount_cents) return [{
    estimate_id:e.id, service_id:0, quantity:1, rate:(balance/100).toFixed(2),
    description:(balance===e.amount_cents ? e.scope : 'Remaining balance · '+e.title).slice(0,250), warranty:false
  }]
  return e.lines.map(line=>({...copyDiscounts(line,true),estimate_id:e.id,service_id:line.service_id,quantity:Number(line.quantity),
    rate:(line.rate_cents/100).toFixed(2),description:line.description ?? '',warranty:false}))
}))
function generateInvoice() {
  const {invoice,generation}=draft.value
  generation.ids=picks.value.map(e=>e.id)
  invoice.estimate_id=generation.ids.length===1 ? generation.ids[0] : null
  const label=picks.value.length===1 ? picks.value[0].title : project.value.title
  const prefix=depositMode.value ? generation.percent+'% deposit · ' :
    picks.value.every(e=>estimateBalance(e)<e.amount_cents) ? 'Remaining balance · ' : ''
  invoice.label=(prefix+label).slice(0,100)
  invoice.lines=generatedLines.value.map(line=>({...line}))
  invoice.amount=(generatedTotal.value/100).toFixed(2)
  generation.open=true
}
onMounted(() => {
  const id = Number(new URLSearchParams(location.search).get('draft'))
  if (!props.isAdmin || !id || !project.value || !canInvoice.value) return
  const item = savedDrafts.value.find(d=>d.id===id)
  if (!item) return
  openDraft(item)
  nextTick(()=>paymentForm.value?.scrollIntoView({block:'start'}))
})
function approveInvoice() {
  review.value.close()
  if (noCharge.value) recordNoCharge()
  else requestPayment()
}
function saveDraft() {
  const state = draft.value
  const { invoice, editing } = state
  if (invoice.processing || stale.value || !invoice.lines.length) return
  const project_id = project.value.id
  invoice.transform(({label, estimate_id, lines, credit_label, credit_amount, request_id}) => ({
    label, estimate_id, lines, credit_label, credit_amount, project_id, ...(editing.id ? {version: editing.version} : {request_id})
  }))
  const options = {preserveScroll:true, onSuccess: () => clearInvoice(state)}
  if (editing.id) invoice.patch('/admin/invoice-drafts/' + editing.id, options)
  else invoice.post('/admin/invoice-drafts', options)
}
function requestPayment() {
  const state = draft.value
  const { invoice, editing } = state
  if (invoice.processing || changed.value || stale.value || noCharge.value || unbilled.value <= 0 || Number(invoice.amount) <= 0) return
  invoice.transform(data => editing.id ? {...data, draft_id: editing.id, draft_version: editing.version} : data)
    .post('/work/projects/' + project.value.id + '/payments', {
      preserveScroll:true, onSuccess: () => clearInvoice(state)
    })
}
function recordNoCharge() {
  const state = draft.value
  const { invoice, editing } = state
  if (!editing.id || invoice.processing || changed.value || stale.value || !noCharge.value) return
  invoice.transform(() => ({version:editing.version}))
    .post('/admin/invoice-drafts/' + editing.id + '/record', {
      preserveScroll:true, onSuccess: () => clearInvoice(state)
    })
}
const declining = ref(null)
const decision = useForm({ decision: '', reason: '' })
function toggleDecline(id) {
  declining.value = id
  decision.reset()
  decision.clearErrors()
}
function canRevisit(offer) {
  return (offer.status === 'declined' || (props.isAdmin && offer.status === 'needs_revision')) && !['completed','cancelled'].includes(project.value.status)
    && props.estimates.find(item => item.project_id === offer.project_id)?.id === offer.id
}
const settlement = useForm({})
function decide(id, value) {
  if (value !== 'declined') decision.reason = ''
  decision.decision = value
  decision.transform(data=>({...data,estimate_version:props.estimates.find(e=>e.id===id).current_version})).post('/work/estimates/' + id + '/decision?detail=1', { onSuccess: () => { tab.value='estimates'; toggleDecline(null); chooseProject(props.estimates.find(e => e.id === id)?.project_id) } })
}
function changeTax() {
  const form = draft.value.invoice
  form.clearErrors('tax_jurisdiction','tax_basis','tax_amount','tax_confirmed','tax_treatment')
  form.tax_confirmed = false
  form.tax_amount = form.tax_treatment==='nontaxable' ? '0.00' : ''
  form.tax_basis = ''
  form.tax_jurisdiction = ''
}
function requireTaxReview(event) {
  if (event.target.name !== 'tax_confirmed') draft.value.invoice.tax_confirmed = false
}
function submit(form, path) {
  form.post('/work/' + path, {
    preserveScroll: true,
    onSuccess: () => {
      const status = form.status
      form.reset()
      form.request_id = crypto.randomUUID()
      if (status) form.status = status
    },
  })
}
</script>

<template>
  <Head :title="title + ' | Shoreline Stack'" />
  <main class="wrap py-10">
    <div class="row">
      <div>
        <div class="eyebrow">{{ detail ? (section==='invoices'?'Invoice':'Estimate') : isAdmin ? 'Administration' : 'Customer portal' }}</div>
        <h1>{{ title }}</h1>
      </div>
      <div v-if="focused && !detail">
        <Link :href="isAdmin ? '/admin/projects' : '/work?view=projects'">← Back to projects</Link>
        <p>{{customer.name}} · Project #{{project.id}} · {{statusText(project.status)}}</p>
      </div>
      <div v-else-if="isAdmin && !detail" class="customer-picker">
      <label class="picker">Customer
        <select name="customer" :value="customer?.id ?? ''" @change="customerLink($event.target.value)">
          <option value="">Choose a customer</option>
          <option v-for="person in customers" :key="person.id" :value="person.id">
            {{ person.name }} · {{ person.email }}{{ person.is_active ? '' : ' (inactive)' }}
          </option>
        </select>
      </label>
      <Link class="btn small secondary" :href="'/work/projects/create'+(customer?'?customer='+customer.id:'')">New project</Link>

      </div>
      <Link v-else-if="!detail" class="btn small" href="/requests/create">Request new work <ArrowUpRight :size="16" /></Link>
    </div>
    <p v-if="notice" role="status"><Check :size="18" />{{ notice }}</p>
    <div v-for="message in decision.errors" role="alert">{{ message }}</div>
    <div v-if="isAdmin && !customer" class="empty">
      <BriefcaseBusiness :size="32" />
      <h2>Choose a customer to get started</h2>
      <p>Prepare an estimate, share progress or request a payment.</p>
      <Link href="/admin?view=customers">Manage customers →</Link>
    </div>
    <template v-else>
      <nav v-if="focused && !detail" aria-label="Project sections" class="project-tabs">
        <template v-for="(label,key) in tabs" :key="key">
          <button v-if="isAdmin || key!=='inquiries'" type="button" :aria-current="tab===key?'page':undefined" @click="tab=key">{{label}}</button>
        </template>
      </nav>
      <div v-if="section==='dashboard'" class="summary-grid">
        <Link v-for="[key,label,value] in summary" :key="key" :href="'/work?view='+key">
          <span>{{label}} ↗</span><strong>{{value}}</strong>
        </Link>
      </div>
      <RecordTable v-else-if="showTable" :title="views[section]" :columns="columns[section]" :rows="recordRows" />
      <p v-else-if="detail && !recordRows.some(row=>row.href.endsWith('&detail='+detail))">Record unavailable. <Link :href="listUrl">Back to {{section}}</Link></p>
      <template v-else>
        <nav v-if="detail" aria-label="Related records" class="related">
          <Link :href="listUrl">← Back to {{source}}</Link>
          <Link v-if="isAdmin" :href="'/admin/customers/'+customer.id">{{customer.name}}</Link>
          <Link :href="projectUrl">View project →</Link>
        </nav>
          <section v-if="isAdmin && project && tab==='inquiries'" class="my-6">
            <h3>Linked inquiries ({{projectInquiries[project.id]?.length || 0}})</h3>
            <p v-if="!projectInquiries[project.id]?.length">No linked inquiries yet.</p>
            <Link v-for="item in projectInquiries[project.id]" :key="item.id" :href="'/admin/inquiries/'+item.id" class="grid py-3 border-b">
              <strong>INQ-{{String(item.id).padStart(5,'0')}} · {{statusText(item.type)}} · {{statusText(item.status)}}</strong>
              <span class="truncate">{{item.message}}</span>
            </Link>
          </section>
      <div v-if="active==='estimates' && project" class="layout single">
      <Link v-if="!detail && isAdmin && project && !['completed','cancelled'].includes(project.status)" class="btn small" :href="'/work/estimates/create?customer='+customer.id+'&project='+project.id+(inquiry?.project_id===project.id?'&inquiry='+inquiry.id:'')">Add estimate</Link>
        <section>
          <h2 v-if="!detail"><FileText />{{ isAdmin ? 'Awaiting a decision' : 'Estimates for review' }}</h2>
          <p v-if="!detail && !openEstimates.length" class="placeholder">No estimates awaiting review.</p>
          <article v-for="offer in openEstimates.filter(e=>matches('estimate-'+e.id))" :key="offer.id">
            <small>Estimate #{{ offer.id }} · v{{offer.current_version}} · {{ projectName(offer.project_id) }}</small>
            <div class="row"><h3>{{ offer.title }}</h3></div>
            <EstimateSummary :offer="offer"/>
            <div class="flex flex-wrap gap-4"><DocumentActivity :estimate="offer"/><EstimateVersions :offer="offer" :restore="isAdmin && canRevisit(offer)"/></div>
            <form v-if="!isAdmin && declining===offer.id" @submit.prevent="decide(offer.id, 'declined')">
              <label>Reason for declining (optional)
                <textarea v-model="decision.reason" maxlength="1000" rows="3" placeholder="What would you like us to change?"></textarea>
              </label>
              <div class="actions">
                <button class="btn small" :disabled="decision.processing">Confirm decline</button>
                <button type="button" class="btn small secondary" :disabled="decision.processing" @click="toggleDecline(null)">Cancel</button>
              </div>
            </form>
            <EstimateResponse v-else-if="!isAdmin" :id="offer.id" :version="offer.current_version" :busy="decision.processing">
            <template #accept><button class="btn small" :disabled="decision.processing" @click="decide(offer.id, 'accepted')">Accept estimate</button></template>
            <template #decline><button class="btn small secondary" :disabled="decision.processing" @click="toggleDecline(offer.id)">Decline estimate</button></template>
          </EstimateResponse>
          </article>
          <details v-if="shownHistory.length" :open="!!detail || isAdmin || history.some(canRevisit)">
            <summary>Estimate history for {{ project.title }} ({{ shownHistory.length }})</summary>
            <div v-for="offer in shownHistory" :key="offer.id" class="entry">
              <div class="row"><strong>#{{ offer.id }} · v{{offer.current_version}} · {{ offer.title }}</strong><span class="badge">{{ statusText(offer.status) }}</span></div>
              <Link v-if="isAdmin && offer.status==='accepted'" class="btn small" :href="'/work/estimates/'+offer.id">Convert estimate</Link>
              <EstimateSummary :offer="offer"/>
              <div class="flex flex-wrap gap-4"><DocumentActivity :estimate="offer"/><EstimateVersions :offer="offer" :restore="isAdmin && canRevisit(offer)"/></div>
              <p v-if="offer.change_request" class="whitespace-pre-wrap break-words"><strong>Requested changes</strong><br>{{offer.change_request}}</p>
              <div v-if="canRevisit(offer)" class="actions">
                <Link v-if="isAdmin" class="btn small" :href="'/work/estimates/create?customer='+customer.id+'&revision='+offer.id+(offer.inquiry_id?'&inquiry='+offer.inquiry_id:'')">{{offer.pending_version?'Resume draft v'+offer.pending_version:'Revise estimate'}}</Link>
                <button v-else class="btn small" :disabled="decision.processing" @click="decide(offer.id,'reconsider')">Reconsider estimate</button>
              </div>
            </div>
          </details>
        </section>
      </div>
      <section class="projects" :class="{'project-overview':['overview','work-order'].includes(active)}">
        <p v-if="!project" class="placeholder">No projects yet.</p>
        <template v-else>
          <template v-if="active==='work-order'">
            <p v-if="!accepted.length" class="placeholder">No work orders yet. Approved estimates appear here once linked to this project.</p>
            <section v-for="offer in accepted" :key="offer.id" class="approved" aria-label="Approved estimate">
              <div class="row">
                <Link :href="'/work/estimates/'+offer.id">Estimate #{{offer.id}} · v{{offer.current_version}}</Link>
                <span class="badge">Approved</span>
              </div>
              <h2>{{offer.title}}</h2>
              <EstimateSummary :offer="offer"/>
            </section>
          </template>
          <template v-if="active==='overview'">
            <div v-if="!focused" class="row">
              <h3>{{project.title}}</h3><span class="badge">{{statusText(project.status)}}</span>
            </div>
            <p v-if="project.description && !accepted.some(e=>e.scope?.trim()===project.description.trim())" class="copy">{{project.description}}</p>
            <div class="overview">
              <div v-if="project.start_date"><small>Project started</small><strong>{{date(project.start_date)}}</strong></div>
              <div><small>Estimated completion</small><strong class="flex items-center gap-2"><CalendarDays :size="16" />{{ target ? date(target) : 'Not set' }}</strong></div>
              <div><small>Approved before tax</small><strong>{{money(total(accepted))}}</strong></div>
              <div v-if="project.tasks.length"><small>Tasks complete</small><strong>{{project.tasks.filter(task=>task.status==='completed').length}} of {{project.tasks.length}}</strong></div>
              <div><small>Unpaid invoices</small><strong>{{money(outstanding)}}</strong></div>
            </div>
          <section v-if="project.tasks.length" aria-label="Project tasks">
            <h2>Project tasks</h2>
            <article v-for="task in project.tasks" :key="task.id">
              <div class="row"><strong>{{task.title}}</strong><span>{{money(task.amount_cents)}}</span></div>
              <p class="copy">{{task.description}}</p>
              <div class="row">
                <small><Link :href="estimateUrl(task.estimate_id)">Estimate #{{task.estimate_id}}</Link></small>
                <select v-if="isAdmin && customer.is_active && !['completed','cancelled'].includes(project.status)"
                  style="width:auto" :aria-label="'Status for '+task.title" :value="task.status"
                  :disabled="taskChange.processing" @change="setProgress(task,$event.target)">
                  <option v-for="(label,key) in taskLabels" :key="key" :value="key">{{label}}</option>
                </select>
                <span v-else class="badge">{{taskLabels[task.status] ?? statusText(task.status)}}</span>
              </div>
              <small v-if="savingTask===task.id && taskChange.processing" role="status">Saving…</small>
              <div v-if="savingTask===task.id && taskChange.errors.status" role="alert">{{taskChange.errors.status}}</div>
            </article>
          </section>
          <section v-if="isAdmin" :key="'details-'+project.id" class="schedule">
            <h2>Project schedule</h2>
            <form @submit.prevent="draft.details.patch('/work/projects/'+project.id,{preserveScroll:true})">
              <label>Start date (visible to customer)<input type="date" v-model="draft.details.start_date"></label>
              <div v-for="message in draft.details.errors" role="alert">{{ message }}</div>
              <button class="btn small" :disabled="draft.details.processing">Save project details</button>
            </form>
          </section>
          <SensitiveData v-if="isAdmin" :key="'private-'+project.id" :project-id="project.id" />
          </template>
          <ProjectCollaboration v-show="['overview','milestones','communication'].includes(active)" :tab="active" @discuss="tab='communication'" :key="'collab-'+project.id" :project="project" :is-admin="isAdmin" :can-edit="!!customer.is_active" />
          <div class="layout single" :key="project.id">
            <section v-if="active==='overview'">
              <h3>Project updates</h3>
              <form v-if="isAdmin && customer.is_active" data-testid="update-form" @submit.prevent="submit(draft.update, 'projects/' + project.id + '/updates')">
                <label>Project status<select name="status" v-model="draft.update.status">
                  <option v-for="status in statuses" :disabled="status==='completed' && !!completionBlock" :key="status" :value="status">{{ statusText(status) }}</option>
                </select></label>
                <small v-if="completionBlock">{{ completionBlock }} <button type="button" class="underline" @click="tab='invoices'">View invoices</button></small>
                <label v-else-if="draft.update.status==='completed' && project.status!=='completed' && unbilled>0">
                  <input type="checkbox" v-model="draft.update.billing_final" required>
                  No further billing is planned. The {{money(unbilled)}} difference may include credits or discounts.
                </label>
                <label>Update for customer<textarea name="body" v-model="draft.update.body" maxlength="4000" rows="3" required></textarea></label>
                <div v-for="message in draft.update.errors" role="alert">{{ message }}</div>
                <button class="btn small" :disabled="draft.update.processing">Post update</button>
              </form>
              <p v-if="!project.updates.length">No updates posted yet.</p>
              <div v-for="update in project.updates" :key="update.id" class="entry">
                <small>{{ date(update.created_at) }} · {{ statusText(update.status) }}</small>
                <p class="copy">{{ update.body }}</p>
              </div>
            </section>
            <section v-if="active==='invoices'">
              <template v-if="!isAdmin">
                <CustomerInvoice v-for="item in customerInvoices" :key="item.reference" :invoice="item"
                  :offers="accepted" :estimate-url="estimateUrl" :date="date" />
                <p v-if="!customerInvoices.length">No matching invoice.</p>
              </template>
              <template v-else>
              <h3 class="flex gap-2 items-center"><ReceiptText :size="20" />Invoices</h3>
              <div v-if="isAdmin && !detail && savedDrafts.length" data-testid="invoice-drafts" class="saved-drafts">
                <strong>Private drafts</strong>
                <small v-for="error in cancellation.errors" role="alert">{{error}}</small>
                <div v-for="item in savedDrafts" :key="item.id" class="entry">
                  <div class="row"><b>{{item.label}}</b><strong>{{money(item.amount_cents)}}</strong></div>
                  <StripePreview v-if="stripeSandbox && canInvoice && item.amount_cents > 0" :key="item.id+'-'+item.version" :draft="item" />
                  <small>{{item.source==='api'?'API':'Admin'}} · Version {{item.version}} · {{date(item.updated_at)}}</small>
                  <div class="row">
                    <details>
                      <summary>Review {{item.lines.length}} {{item.lines.length===1?'service':'services'}}</summary>
                      <ServiceBreakdown :lines="item.lines" :invoice="item" />
                    </details>
                    <button type="button" :disabled="cancellation.processing || draft.invoice.processing" @click="cancelDraft(item)">Cancel draft</button>
                    <button v-if="canInvoice" class="btn small secondary" type="button"  :disabled="draft.invoice.processing" @click="openDraft(item)">Open draft</button>
                  </div>
                </div>
              </div>
              <section v-if="canInvoice && !draft.generation.open" class="generator">
                <h3>Invoice from approved estimates</h3>
                <p v-if="!billable.length || unbilled<=0">No approved balance available.</p>
                <template v-else>
                  <label v-for="offer in billable" :key="offer.id" class="choice">
                    <input v-if="billable.length>1" type="checkbox" style="width:auto" v-model="draft.generation.chosen" :value="offer.id">
                    <span>#{{offer.id}} · {{offer.title}}</span><strong>{{money(estimateBalance(offer))}}</strong>
                  </label>
                  <label v-if="depositEligible" class="choice">
                    <input type="checkbox" style="width:auto" v-model="draft.generation.deposit">Invoice a deposit
                  </label>
                  <label v-if="depositMode">Deposit percentage
                    <input type="number" min="1" max="99" step="1" v-model.number="draft.generation.percent">
                  </label>
                  <small v-if="invalidDeposit" role="alert">Choose a whole percentage from 1 to 99 that leaves at least one cent to bill on each estimate.</small>
                  <div v-else-if="picks.length" class="choice">
                    <strong>{{money(generatedTotal)}} before tax</strong>
                    <span v-if="depositMode">{{money(pickedTotal-generatedTotal)}} left to invoice</span>
                  </div>
                  <p v-if="generatedLines.length>25">Select fewer estimates to stay within 25 services.</p>
                  <p v-if="pickedTotal>unbilled">Only {{money(unbilled)}} remains on this project. Adjust the draft before saving.</p>
                  <button type="button" class="btn small" :disabled="!picks.length || invalidDeposit || generatedLines.length>25" @click="generateInvoice">Generate invoice</button>
                  <small>Review and edit before saving. Nothing is sent automatically.</small>
                </template>
                <button type="button" class="btn small secondary" @click="draft.generation.open=true">Create manually</button>
              </section>
              <form v-if="canInvoice && draft.generation.open" ref="paymentForm" data-testid="payment-form" @input="requireTaxReview" @submit.prevent="review.showModal()">
                <small v-if="unbilled <= 0">Fully billed. Add services and apply warranty coverage or full credit to record no-charge work.</small>
                <div v-if="draft.editing.id" class="row">
                  <strong>Editing draft #{{draft.editing.id}} · Version {{draft.editing.version}}</strong>
                  <button type="button" :disabled="draft.invoice.processing" @click="openDraft()">Cancel editing</button>
                </div>
                <button v-if="!draft.editing.id" class="justify-self-start" type="button" @click="openDraft()">← Back to invoice options</button>
                <p v-if="sources.length">Based on {{sources.map(e=>'#'+e.id+' · '+e.title).join(', ')}}</p>
                <label v-else>Approved estimate
                  <select name="estimate_id" v-model="draft.invoice.estimate_id" @change="draft.invoice.tax_confirmed=false">
                    <option :value="null">Entire project</option>
                    <option v-for="offer in accepted" :key="offer.id" :value="offer.id">#{{offer.id}} · {{offer.title}} · {{money(estimateBalance(offer))}} unbilled</option>
                  </select>
                </label>
                <label>Invoice label<input name="label" v-model="draft.invoice.label" maxlength="100" placeholder="Deposit" required></label>
                <ServiceLines invoice :key="draft.invoice.request_id" :catalog="invoiceCatalog" :estimates="sources" :form="draft.invoice" @changed="draft.invoice.tax_confirmed = false" />
                <label>Subtotal before tax (USD)<input name="amount" v-model="draft.invoice.amount" :readonly="draft.invoice.lines.length > 0" inputmode="decimal" placeholder="0.00" required></label>
                <small>{{ money(unbilled) }} remaining to invoice</small>
                <div class="draft-tools">
                  <button class="btn small secondary" type="button" :disabled="draft.invoice.processing || stale || !draft.invoice.lines.length || !draft.invoice.label.trim() || (draft.editing.id && !changed) || (unbilled <= 0 && !noCharge)" @click="saveDraft">Save draft</button>
                  <small>Drafts save the label, service lines and credits. Saving clears tax details and the payment link. Customers cannot see drafts.</small>
                  <small v-if="stale" role="alert">This draft has changed or is no longer available. Reopen the latest version or cancel editing.</small>
                  <small v-else-if="changed" role="status">Save your changes and reopen the draft to continue.</small>
                  <div v-for="message in draft.invoice.errors" role="alert">{{ message }}</div>
                </div>
                <template v-if="noCharge">
                  <strong>Fully credited · $0.00 due</strong>
                  <small v-if="!draft.editing.id">Save this draft and reopen it to record the no-charge work.</small>
                  <template v-else-if="!changed && !stale">
                    <small>This adds a no-charge invoice to the customer portal. No email or payment request will be sent.</small>
                    <button class="btn small" :disabled="draft.invoice.processing || draft.invoice.amount !== '0.00'">Record no-charge invoice</button>
                  </template>
                </template>
                <template v-else-if="unbilled > 0">
                <label>Sales tax
                  <select name="tax_treatment" v-model="draft.invoice.tax_treatment" required @change="changeTax">
                    <option value="" disabled>Choose tax treatment</option>
                    <option value="nontaxable">No sales tax</option>
                    <option value="taxable">Taxable</option>
                    <option value="mixed">Mixed · itemized on invoice</option>
                    <option value="exempt">Exempt customer · evidence on file</option>
                    <option value="no_collection">No collection obligation confirmed</option>
                  </select>
                </label>
                <template v-if="draft.invoice.tax_treatment && draft.invoice.tax_treatment!=='nontaxable'">
                  <label>Tax jurisdiction<input name="tax_jurisdiction" v-model="draft.invoice.tax_jurisdiction" placeholder="Country, state and locality" maxlength="100" required></label>
                  <label>Sales tax (USD)<input name="tax_amount" v-model="draft.invoice.tax_amount" inputmode="decimal" placeholder="Enter 0 if none" required></label>
                  <label>Private rationale or evidence reference<textarea name="tax_basis" v-model="draft.invoice.tax_basis" minlength="5" maxlength="500" required></textarea></label>
                  <label class="flex items-start gap-2"><input type="checkbox" name="tax_confirmed" style="width:auto" v-model="draft.invoice.tax_confirmed" required>I verified the service location, tax treatment and total.</label>
                </template>
                <strong v-if="draft.invoice.amount && draft.invoice.tax_amount">Total due {{money(Math.round(Number(draft.invoice.amount)*100)+Math.round(Number(draft.invoice.tax_amount)*100))}}</strong>
                <small v-if="stripeSandbox">Stripe sandbox · Approval creates a test payment link. No real charges.</small>
                <label v-else>Stripe invoice URL<input name="invoice_url" type="url" v-model="draft.invoice.invoice_url" maxlength="2048" required></label>
                <button class="btn small" :disabled="draft.invoice.processing || changed || stale">{{draft.invoice.processing ? 'Preparing invoice…' : 'Request payment'}}</button>
                </template>
              </form>
              <dialog v-if="canInvoice" ref="review" aria-label="Invoice review">
                <h2>Review invoice</h2>
                <p>{{ customer.name }} · {{customer.email}}</p>
                <p>{{project.title}} · {{sources.length ? sources.map(e=>'Estimate #'+e.id).join(', ') : draft.invoice.estimate_id ? 'Estimate #'+draft.invoice.estimate_id : 'Entire project'}}</p>
                <strong>{{draft.invoice.label}}</strong>
                <p v-for="(line,index) in draft.invoice.lines" :key="index">{{line.quantity}} × {{invoiceCatalog.find(s=>s.id===line.service_id)?.name}} · {{money(Math.round(Number(line.rate)*100))}} {{line.warranty?'· Warranty':''}} {{line.description}}</p>
                <p v-if="draft.invoice.credit_label">{{draft.invoice.credit_label}} · −{{money(Math.round(Number(draft.invoice.credit_amount)*100))}}</p>
                <p v-if="!noCharge">After credits {{money(Math.round(Number(draft.invoice.amount)*100))}} · Tax {{money(Math.round(Number(draft.invoice.tax_amount)*100))}}</p>
                <h3>Total due {{money(Math.round(Number(draft.invoice.amount)*100)+(noCharge?0:Math.round(Number(draft.invoice.tax_amount)*100)) )}}</h3>
                <p>{{noCharge?'This record will appear in the customer portal without requesting payment.':stripeSandbox ? 'Approval creates a Stripe test invoice and publishes its payment link in the staging portal.' : 'This publishes the Stripe link in the portal and triggers a customer notification.'}}</p>
                <div class="row">
                  <button class="btn secondary small" @click="review.close()">Back to editing</button>
                  <button class="btn small" :disabled="draft.invoice.processing || changed || stale" @click="approveInvoice">{{noCharge?'Confirm no-charge record':'Approve payment request'}}</button>
                </div>
              </dialog>
              <div v-if="recorded.some(i=>matches(reference('NC',i.id)))" data-testid="warranty-invoices">
                <div v-for="item in recorded.filter(i=>matches(reference('NC',i.id)))" :key="item.id" class="entry">
                  <div class="row"><strong>{{item.label}}</strong><strong>$0.00 due</strong></div>
                  <small v-if="item.estimate_id"><Link :href="estimateUrl(item.estimate_id)">Estimate #{{item.estimate_id}} →</Link></small>
                  <small>{{reference('NC',item.id)}} · Recorded {{date(item.recorded_at)}}</small>
                  <ServiceBreakdown :lines="item.lines" :invoice="item" title="Covered services" />
                <DocumentActivity :invoice="item"/>
                  <a :href="'/work/invoices/covered/'+item.id+'/print'" target="_blank" rel="noopener">Print invoice ↗</a>
                </div>
              </div>
              <p v-if="!invoices.length && !recorded.length">No invoices yet.</p>
              <p v-else-if="isAdmin && outstanding">Verify receipt in Stripe before marking an invoice paid.</p>
              <div v-for="message in settlement.errors" role="alert">{{ message }}</div>
              <div v-for="invoice in invoices.filter(i=>matches(reference('INV',i.id)))" :key="invoice.id" class="entry">
                <div class="row"><strong>{{ invoice.label }}</strong><strong>{{ money(invoice.amount_cents) }}</strong></div>
                <small>{{reference('INV',invoice.id)}} · <a :href="'/work/invoices/issued/'+invoice.id+'/print'" target="_blank" rel="noopener">{{invoice.paid_at ? 'Print receipt' : 'Print invoice'}} ↗</a></small>
                <small v-if="invoice.estimate_id"><Link :href="estimateUrl(invoice.estimate_id)">Estimate #{{invoice.estimate_id}} →</Link></small>
                <ServiceBreakdown :lines="invoice.lines" :invoice="invoice" />
                <DocumentActivity :invoice="invoice"/>
                <small v-if="invoice.tax_cents != null">Subtotal {{money(invoice.amount_cents-invoice.tax_cents)}} · Sales tax {{money(invoice.tax_cents)}}<template v-if="invoice.tax_jurisdiction"> · {{invoice.tax_jurisdiction}}</template></small>
                <small v-else-if="isAdmin">Legacy invoice · tax breakdown unavailable</small>
                <small v-if="invoice.paid_at">Paid · {{ date(invoice.paid_at) }}</small>
                <div class="row">
                  <a :href="invoice.invoice_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1">
                    {{ invoice.paid_at || isAdmin ? 'View invoice' : 'Pay invoice' }}<ArrowUpRight :size="16" />
                  </a>
                  <button v-if="isAdmin && !invoice.paid_at" class="btn small secondary" :disabled="settlement.processing"
                          @click="settlement.post('/work/payments/' + invoice.id + '/paid', { preserveScroll: true })">Mark paid</button>
                </div>
              </div>
              </template>
            </section>
          </div>
        </template>
      </section>
      </template>
    </template>
  </main>
</template>

<style scoped>
.related{display:flex;flex-wrap:wrap;gap:1rem;margin:1rem 0;font-weight:650;color:var(--sea)}
.summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr));gap:1rem;margin-top:2rem}
.summary-grid a{padding:1.35rem;border:1px solid var(--line);border-radius:14px;background:var(--paper);color:var(--sea);font-weight:600}
.summary-grid a:hover{border-color:var(--sea)}
.summary-grid strong{display:block;margin-top:.7rem;font-size:1.8rem;color:var(--ink)}
.generator{display:grid;gap:14px;padding:18px;background:var(--wash);border-radius:14px;justify-items:start}
.generator .choice{display:flex;align-items:center;gap:12px;width:100%;padding:12px;background:var(--paper);border-radius:8px}
.choice strong{margin-left:auto}
.project-tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid var(--line);margin:1rem 0 1.5rem}
.project-tabs button{font-weight:650;padding:10px 14px;border-bottom:3px solid transparent}
.project-tabs button:hover,.project-tabs [aria-current]{background:var(--wash);color:var(--sea);border-color:var(--sea);border-radius:8px 8px 0 0}
dialog{margin:auto;width:min(92vw,510px);padding:24px;border:1px solid var(--line);border-radius:18px;background:var(--paper);color:var(--text);overflow-wrap:anywhere}
dialog::backdrop{background:#071c2cb0}
dialog p{margin:.75rem 0}
.customer-picker{display:flex;align-items:end;flex-wrap:wrap;gap:.75rem;max-width:100%}
.customer-picker select{max-width:100%}
.project-picker{margin-bottom:1rem}
.project-picker form{align-items:end;margin-top:1rem}
.project-picker select{max-width:100%}
main{overflow-wrap:anywhere}
h1{font-size:clamp(2rem,5vw,3rem);margin:10px 0}
h2{display:flex;align-items:center;gap:10px;font-size:1.55rem;margin:0}
h2 svg,h3 svg,.empty svg{color:var(--sea)}
h3{margin:8px 0 16px}
.row,.overview{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;width:100%}
.picker{max-width:100%;width:360px;font-size:14px}
.layout,.pair{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:28px;align-items:start;margin-top:28px}
.pair{gap:14px;margin:0;align-items:end}
.single{grid-template-columns:1fr}
.single section{max-width:800px}
.overview,.placeholder,.empty,[role=status]{background:var(--wash);padding:20px;border-radius:14px;margin:18px 0}
.overview h3,.row h3{margin:6px 0}
.overview strong{font-size:1.1rem}
.overview small{margin-bottom:6px}
.badge{display:inline-block;font-size:13px;font-weight:750;text-transform:capitalize;color:var(--sea)}
.empty{text-align:center;padding:56px 18px}
.empty svg{margin:0 auto 16px}
.empty h2{justify-content:center}
.projects{margin-top:32px;padding-top:28px;border-top:1px solid var(--line)}
.projects.project-overview{max-width:920px;margin:0 auto;padding:0;border:0}
.approved{display:grid;gap:14px;min-width:0;margin-bottom:18px;background:var(--paper);color:var(--ink);padding:clamp(16px,3vw,32px);border-radius:18px;border:1px solid var(--line)}
.approved a{color:var(--sea);font-weight:700}
.schedule{margin:20px 0}
.schedule h2{margin-bottom:10px}
.project-overview .single section{max-width:none}
.entry{padding:16px 0;border-bottom:1px solid var(--line)}
.entry .row+.row,.entry small+.row{margin-top:8px}
.saved-drafts{background:var(--wash);border-radius:12px;padding:16px;margin-bottom:14px}
.saved-drafts .entry:last-child{border:0;padding-bottom:0}
.saved-drafts details{max-width:100%;min-width:0}
.draft-tools{display:grid;gap:8px;justify-items:start;padding-bottom:14px;border-bottom:1px solid var(--line)}
.copy{white-space:pre-wrap;margin:6px 0 12px}
article{margin-top:18px}
form{grid-template-columns:minmax(0,1fr)}
label,input,select,textarea{min-width:0;max-width:100%}
input[readonly]{background:var(--wash);color:var(--ink);font-weight:750}
button:disabled{opacity:.55;cursor:wait}
[role=status]{display:flex;align-items:center;gap:8px;color:var(--sea);font-weight:700}
@media(max-width:900px){.layout{grid-template-columns:minmax(0,1fr)}.picker{width:100%}}
@media(max-width:550px){.pair{grid-template-columns:minmax(0,1fr)}.overview{display:grid;gap:16px}.projects{padding-top:18px}}
</style>
