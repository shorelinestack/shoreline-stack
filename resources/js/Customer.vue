<script setup>
import CompanyFields from './CompanyFields.vue'
import RecordTable from './RecordTable.vue'
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, ArrowUpRight, LockKeyhole } from 'lucide-vue-next'
import OrganizationForm from './OrganizationForm.vue'

const props = defineProps(['discountCatalog','defaultDiscounts','customer', 'summary', 'tab', 'records', 'notice'])
const customer = computed(() => props.customer)
const path = '/admin/customers/' + props.customer.id
const work = '/work?customer=' + props.customer.id
const tabs = ['overview', 'inquiries', 'estimates', 'projects', 'billing', 'notes', 'activity']
const profile = useForm({
  company:props.customer.company ?? '', company_website:props.customer.company_website ?? '',
  name: props.customer.name, email: props.customer.email, phone: props.customer.phone ?? '',
  is_active: props.customer.is_active
})
const discounts = useForm({ids:[...props.defaultDiscounts]})
const notes = useForm({ admin_notes: props.customer.admin_notes ?? '' })
const money = cents => (cents / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD' })
const date = value => value ? new Date(value.slice(0, 10) + 'T12:00:00').toLocaleDateString('en-US', { dateStyle: 'medium' }) : '—'
const metrics = computed(() => [
  ['Inquiries', props.summary.inquiries, 'inquiries'],
  ['Pending estimates', props.summary.pending, 'estimates'],
  ['Active projects', props.summary.active, 'projects'],
  ['Unpaid invoices', money(props.summary.due), 'billing'],
  ['Paid to date', money(props.summary.paid), 'billing']
])
function destination(row) {
  if (props.tab === 'inquiries' || row.event === 'Inquiry received') return '/admin/inquiries/' + row.id
  const project = props.tab === 'projects' ? row.id : row.project_id
  return project ? work + '&project=' + project : work
}
const columns=computed(()=>['activity','overview'].includes(props.tab)?['Activity','Event','Date']:
  props.tab==='inquiries'?['Inquiry','Status','Received']:['Record','Status',props.tab==='billing'?'Issued':'Target','Total'])
function rowFor(r) {
  const href=destination(r)
  if(r.event) return {key:r.event+r.id,href,cells:[r.title,r.event,date(r.occurred_at)]}
  if(props.tab==='inquiries') return {href,note:'INQ-'+String(r.id).padStart(5,'0')+' · '+r.type,cells:[r.message.slice(0,85),r.status,date(r.created_at)]}
  if(props.tab==='estimates') return {href:'/work/estimates/'+r.id,note:'#'+r.id+' · v'+r.current_version,cells:[r.title,r.status,date(r.due_date),money(r.amount_cents)]}
  const suffix=props.tab==='billing'?'&tab=invoices&detail=SS-INV-'+String(r.id).padStart(6,'0'):''
  return {href:href+suffix,note:r.label||'#'+r.id,cells:[r.title,r.status?.replaceAll('_',' ')||(r.paid_at?'Paid':'Unpaid'),date(r.created_at||r.due_date),money(r.amount_cents)]}
}
</script>

<template>
  <Head :title="customer.name + ' | Customers'"/>
  <main class="wrap py-8">
    <Link class="inline-flex items-center gap-2 text-sm" href="/admin?view=customers"><ArrowLeft :size="16"/> Customers</Link>
    <div class="flex flex-wrap justify-between items-center gap-4 my-5">
      <div>
        <h1>{{customer.organization?.name || customer.name}}</h1>
        <small>Customer #{{customer.id}} · {{customer.is_active ? 'Active' : 'Inactive'}} · Joined {{date(customer.created_at)}}</small>
      </div>
      <Link :href="work" class="btn small">Open workspace <ArrowUpRight :size="16"/></Link>
    </div>
    <div class="metrics">
      <Link v-for="[label, value, key] in metrics" :key="label" :href="path+'?tab='+key">
        <small>{{label}}</small><strong>{{value}}</strong>
      </Link>
    </div>
    <nav aria-label="Customer sections">
      <Link v-for="key in tabs" :key="key" :href="path+'?tab='+key" :aria-current="tab===key ? 'page' : undefined">{{key}}</Link>
    </nav>
    <p v-if="notice" role="status">{{notice}}</p>
    <div :class="{overview:tab==='overview'}">
      <div v-if="tab==='overview'">
        <form class="panel" v-if="discountCatalog.length" @submit.prevent="discounts.put('/admin/catalog/customers/'+customer.id+'/discounts',{preserveScroll:true})">
          <h2>Default discounts</h2>
          <small>Applied to new estimates only. You can adjust or remove them before sending.</small>
          <label v-for="d in discountCatalog" :key="d.id"><input type="checkbox" style="width:auto" v-model="discounts.ids" :value="d.id"> {{d.description}} · {{d.type==='fixed'?'$'+d.value:d.value+'%'}}</label>
          <p v-for="error in discounts.errors" role="alert">{{error}}</p>
          <button class="btn small justify-self-start" :disabled="discounts.processing">Save discounts</button>
        </form>
        <form class="panel" @submit.prevent="profile.patch(path,{preserveScroll:true})">
          <h2>Contact & access</h2>
          <label>Name<input v-model="profile.name" maxlength="100" required></label>
          <label>Email<input v-model="profile.email" type="email" maxlength="254" required></label>
          <small v-if="profile.email!==customer.email" class="warning">Changing email signs the customer out and resets their password. They’ll need to use Forgot password.</small>
          <CompanyFields v-if="!customer.organization" :form="profile"/>
          <label>Phone<input v-model="profile.phone" type="tel" maxlength="40"></label>
          <label>Account access<select v-model="profile.is_active"><option :value="true">Active</option><option :value="false">Inactive</option></select></label>
          <small v-if="customer.is_active&&!profile.is_active" class="warning">Saving will sign the customer out and block sign-in.</small>
          <small>{{customer.email_verified_at?'Email verified':'Email unverified'}} · {{summary.paired?'Authenticator paired':'No authenticator paired'}}</small>
          <div role="alert" v-for="(error,field) in profile.errors" :key="field">{{error}}</div>
          <button class="btn small justify-self-start" :disabled="profile.processing">Save changes</button>
        </form>
        <OrganizationForm v-if="customer.organization" :key="customer.organization?.id ?? 'individual'" :customer-id="customer.id" :organization="customer.organization" :company="customer.company"/>
      </div>
      <form v-if="tab==='notes'" class="panel" @submit.prevent="notes.patch(path+'/notes',{preserveScroll:true})">
        <h2 class="flex gap-2 items-center"><LockKeyhole :size="18"/>Private notes</h2>
        <label>Only administrators can read these notes.<textarea v-model="notes.admin_notes" rows="8" maxlength="4000"/></label>
        <div v-if="notes.errors.admin_notes" role="alert">{{notes.errors.admin_notes}}</div>
        <button class="btn small justify-self-start" :disabled="notes.processing">Save notes</button>
      </form>
      <section v-else class="panel">
        <div class="flex justify-between gap-2 items-center">
          <h2 class="capitalize">{{tab==='overview'?'Recent activity':tab}}</h2>
          <Link v-if="tab==='overview'" :href="path+'?tab=activity'" class="text-sm">View all →</Link>
        </div>
        <RecordTable v-if="records.data.length" :title="tab" :columns="columns" :rows="records.data.map(rowFor)"/>
        <p v-if="!records.data.length">No {{tab==='overview'?'activity':tab==='billing'?'invoices':tab}} yet.</p>
        <div v-if="tab!=='overview'" class="flex gap-4">
          <Link v-if="records.prev_page_url" :href="records.prev_page_url">← Previous</Link>
          <Link v-if="records.next_page_url" :href="records.next_page_url">Next →</Link>
        </div>
      </section>
    </div>
  </main>
</template>

<style scoped>
main{overflow-wrap:anywhere}
h1{font-size:clamp(1.9rem,4vw,2.8rem);margin:0 0 6px}
h2{font-size:1.3rem;margin:0}
.metrics,.overview{display:grid;gap:12px;grid-template-columns:repeat(5,minmax(0,1fr))}
.overview{grid-template-columns:minmax(0,1fr) minmax(0,1.2fr);align-items:start;gap:20px}
.panel,.metrics a{padding:20px;background:var(--paper);border-radius:16px;border:1px solid var(--line)}
.metrics a{padding:14px}.metrics a:hover{border-color:var(--sea)}
.metrics strong{font-size:1.25rem;color:var(--ink)}
small{display:block}
nav{display:flex;flex-wrap:wrap;gap:12px 22px;padding:22px 0;margin-bottom:20px;border-bottom:1px solid var(--line);text-transform:capitalize}
form.panel{grid-template-columns:minmax(0,1fr);max-width:none}
.entry{display:flex;gap:10px;align-items:center;padding:16px 0}
.entry+.entry{border-top:1px solid var(--line)}
.entry>div:first-child{flex:1;min-width:0}
.entry strong{color:var(--ink)}.entry:hover strong{color:var(--sea)}
.warning{color:var(--alert)}
@media(max-width:1120px){.metrics{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:760px){.overview{grid-template-columns:minmax(0,1fr)}.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.metrics a:last-child{grid-column:1/-1}.entry svg{display:none}}
</style>
