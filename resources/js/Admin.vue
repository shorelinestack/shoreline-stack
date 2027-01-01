<script setup>
import CompanyFields from './CompanyFields.vue'
import RecordTable from './RecordTable.vue'
import { computed, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { ArrowRight, BriefcaseBusiness, FileText, Inbox, ReceiptText, RotateCcw, Search } from 'lucide-vue-next'

const props = defineProps(['accounts', 'counts', 'filters', 'notice', 'records', 'statuses'])
const customers = computed(() => props.filters.view === 'customers')
const metrics = [
  ['inquiries', 'New inquiries', Inbox, '/admin?view=inquiries&status=new'],
  ['awaiting', 'Accepted · Awaiting conversion', FileText, '/admin/estimates?awaiting=1'],
  ['estimates', 'Pending estimates', FileText, '/admin/estimates?open=1'],
  ['projects', 'Active projects', BriefcaseBusiness, '/admin/projects?open=1'],
  ['payments', 'Unpaid invoices', ReceiptText, '/admin/invoices?open=1'],
]
const money = cents => (cents/100).toLocaleString('en-US',{style:'currency',currency:'USD'})
const search = ref(props.filters.q ?? '')
const status = ref(props.filters.status ?? '')
const type = ref(props.filters.type ?? '')
function resetFilters() {
  search.value = status.value = type.value = ''
  router.get('/admin', props.filters.view ? {view: props.filters.view} : {})
}
function filter() {
  router.get('/admin', {
    view: customers.value ? 'customers' : 'inquiries',
    q: search.value || undefined,
    status: status.value || undefined,
    type: type.value || undefined,
  })
}
const creating = ref(false)
const customer = useForm({ company:'', company_website:'', name: '', email: '', phone: '', is_active: true })
const dateText = value => new Date(value.replace(' ', 'T') + 'Z').toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'})
const label = value => value.replaceAll('_',' ')
const rows=computed(()=>props.records.data.map(r=>({
  href:'/admin/'+(customers.value?'customers':'inquiries')+'/'+r.id,
  note:customers.value?(r.organization?r.name:'Individual'):'INQ-'+String(r.id).padStart(5,'0')+' · '+r.type,
  cells:customers.value?[r.organization?.name||r.name,r.email,r.is_active?'Active':'Inactive']:
    [r.message.slice(0,85)+(r.message.length>85?'…':''),r.name,dateText(r.created_at),label(r.status)]
})))
</script>

<template>
  <Head title="Administration | Shoreline Stack" />
  <main class="wrap py-10">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h1>{{customers?'Customers':filters.view?'Inquiries':'Dashboard'}}</h1>
      <button v-if="customers" class="btn small" @click="creating=!creating" :aria-expanded="creating">{{ creating ? 'Cancel' : '+ New customer' }}</button>
      <Link v-else class="btn small" href="/work/projects/create">New project <ArrowRight :size="16" /></Link>
    </div>
    <div class="metrics" v-if="!filters.view">
      <Link v-for="[key, label, icon, url] in metrics" :key="key" :href="url">
        <component :is="icon" :size="20" />
        <strong>{{ counts[key] }}</strong><small>{{ label }}</small>
        <small v-if="key==='payments'">{{ (counts.outstanding/100).toLocaleString('en-US',{style:'currency',currency:'USD'}) }} due</small>
      </Link>
    </div>
    <div v-if="!filters.view" class="finance">
      <Link href="/admin/payments">Payments received <strong>{{money(counts.collected)}}</strong></Link>
      <span>Recorded tax included <strong>{{money(counts.sales_tax)}}</strong></span>
      <Link href="/admin/invoices?drafts=1">Drafts to review <strong>{{counts.drafts}} →</strong></Link>
    </div>
    <h2 v-if="!filters.view">Recent inquiries</h2>
    <p v-if="notice" role="status">{{ notice }}</p>
    <form v-if="customers && creating" @submit.prevent="customer.post('/admin/customers')" class="editor-panel">
      <h2>New customer</h2>
      <div class="grid sm:grid-cols-3 gap-4">
        <label>Name<input v-model="customer.name" required maxlength="100"></label>
        <label>Email<input type="email" v-model="customer.email" required maxlength="254"></label>
        <label>Phone<input type="tel" v-model="customer.phone" maxlength="40"></label>
      </div>
      <div class="grid sm:grid-cols-2 gap-4"><CompanyFields :form="customer"/></div>
      <small>New active customers receive a link to set their password.</small>
      <label>Account access<select v-model="customer.is_active"><option :value="true">Active</option><option :value="false">Inactive</option></select></label>
      <div v-for="(message, field) in customer.errors" :key="field" role="alert">{{ message }}</div>
      <button class="btn" :disabled="customer.processing">Create customer</button>
    </form>
    <div class="workspace">
      <section>
        <form class="filter" @submit.prevent="filter">
          <select v-if="customers" v-model="type" aria-label="Account type" @change="filter">
            <option value="">All types</option><option value="individual">Individual</option><option value="organization">Organization</option>
          </select>
          <input type="search" aria-label="Search" v-model="search" maxlength="100" placeholder="Search…">
          <select v-if="!customers" v-model="status" aria-label="Filter by status" @change="filter">
            <option value="">Inbox · all active and closed</option>
            <option v-for="value in statuses" :key="value" :value="value">{{ label(value) }}</option>
          </select>
          <div class="flex gap-2">
            <button class="btn small" aria-label="Search records"><Search :size="16" /></button>
            <button type="button" class="btn small secondary" aria-label="Reset filters" title="Reset filters" @click="resetFilters"><RotateCcw :size="16" /></button>
          </div>
        </form>
        <RecordTable v-if="records.data.length" :title="customers?'Customers':'Inquiries'"
          :columns="customers?['Customer','Email','Status']:['Inquiry','Customer','Received','Status']" :rows="rows"/>
        <p v-if="!records.data.length">No matches. <button type="button" @click="resetFilters">Clear all filters</button></p>
        <div class="flex gap-3 my-3">
          <Link v-if="records.prev_page_url" :href="records.prev_page_url">← Previous</Link>
          <Link v-if="records.next_page_url" :href="records.next_page_url">Next →</Link>
        </div>
      </section>
    </div>
  </main>
</template>

<style scoped>
.finance{display:flex;flex-wrap:wrap;gap:18px;justify-content:space-between;margin:0 0 28px;padding:18px;background:var(--wash);border-radius:14px}
.finance strong{display:block;font-size:1.2rem}
h1{font-size:clamp(2rem,5vw,3rem)}
h2{font-size:1.6rem;margin:0}
.metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:1.5rem 0}
.metrics a,.record{padding:16px;border:1px solid var(--line);border-radius:12px}
.metrics svg,.badge{float:right}
.metrics strong{font-size:1.8rem;color:var(--ink)}
.metrics a,.record,.editor-panel,.filter input,.filter select{background:var(--paper)}
.metrics small{display:block}
.workspace{margin-top:20px}
.filter{display:flex;gap:8px;padding:0;border:none;margin-bottom:14px;flex-wrap:wrap}
.filter input,.filter select{min-width:0;margin:0;font-size:14px;flex:1 1 180px}
.filter input{flex-grow:3}
.record{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr) auto auto;align-items:center;gap:18px;margin-bottom:9px;color:var(--ink);overflow-wrap:anywhere}
.record:hover,.metrics a:hover{border-color:var(--sea)}
.record small{display:block;color:var(--text);margin-top:4px}
.summary>span{display:block;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.kind{font-size:13px;font-weight:700;color:var(--sea);background:var(--sky);padding:4px 10px;border-radius:16px;text-transform:capitalize}
.muted{color:var(--text);background:var(--wash)}
@media(max-width:1000px){.metrics{grid-template-columns:1fr 1fr}.record{grid-template-columns:minmax(0,1fr) auto;gap:8px}.record svg{display:none}.summary{grid-column:1/-1;grid-row:2}.kind{max-width:120px}}
</style>
