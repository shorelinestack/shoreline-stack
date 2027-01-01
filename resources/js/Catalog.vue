<script setup>
import RecordTable from './RecordTable.vue'
import {computed, ref, nextTick} from 'vue'
import {Head, Link, useForm} from '@inertiajs/vue3'
import {Archive, ArchiveRestore, Pencil, Plus, Search, X} from 'lucide-vue-next'

const props = defineProps(['discountCatalog','services', 'notice'])
const units = {fixed:'Fixed price', hour:'Hourly', month:'Monthly'}
const usd = new Intl.NumberFormat('en-US',{style:'currency', currency:'USD'})
const query = ref('')
const archived = ref(false)
const activeCount = computed(() => props.services.filter(s => s.active).length)
const rows = computed(() => props.services.filter(s =>
  Boolean(s.active) !== archived.value &&
  (s.name+' '+s.code).toLowerCase().includes(query.value.trim().toLowerCase())
))
const endpoint = '/admin/catalog'
const dialog = ref()
const nameInput = ref()
const current = ref(null)
const changingStatus = ref(false)
const discount = useForm({description:'',type:'percent',value:''})
const form = useForm({name:'', code:'', unit:'fixed', rate:'', tax_note:''})
const availability = useForm({active:false})
const busy = computed(() => form.processing || availability.processing)
async function open(service = null, toggle = false) {
  current.value = service
  changingStatus.value = toggle
  form.reset().clearErrors()
  availability.clearErrors()
  if (toggle) {
    availability.active = !service.active
  } else if (service) {
    form.name = service.name
    form.code = service.code
    form.unit = service.unit
    form.rate = service.rate_cents == null ? '' : (service.rate_cents/100).toFixed(2)
    form.tax_note = service.tax_note ?? ''
  }
  await nextTick()
  dialog.value.showModal()
  nameInput.value?.focus()
}
function save() {
  if (busy.value) return
  const options = {preserveScroll:true, onSuccess:() => {
    dialog.value.close()
    if (!current.value) { archived.value = false; query.value = '' }
  }}
  if (changingStatus.value) availability.patch(endpoint+'/'+current.value.id+'/availability', options)
  else if (current.value) form.patch(endpoint+'/'+current.value.id, options)
  else form.post(endpoint, options)
}
function serviceRow(s) {
  return {href:s.id,service:s,action:'Edit '+s.name,open:()=>open(s),toggle:s.active?'Archive':'Restore',
    cells:[s.name,units[s.unit],s.rate_cents==null?'By quote':usd.format(s.rate_cents/100)],note:s.code}
}
</script>

<template>
  <Head title="Service catalog | Shoreline Stack"/>
  <main class="wrap py-10">
    <div class="bar">
      <h1>Service catalog</h1>
      <button class="btn small" @click="open()"><Plus :size="17"/>Add service</button>
    </div>
    <p>Set starting prices for new estimates and invoices. <Link href="/work">Open workspace →</Link></p>
    <div v-if="notice" role="status">{{ notice }}</div>
    <div class="bar tools">
      <div role="group" aria-label="Service availability">
        <button :aria-pressed="!archived" @click="archived=false">Active · {{activeCount}}</button>
        <button :aria-pressed="archived" @click="archived=true">Archived · {{services.length-activeCount}}</button>
      </div>
      <label class="search">
        <Search :size="17"/>
        <input type="search" v-model="query" aria-label="Search services" placeholder="Search by name or code">
      </label>
    </div>
    <div class="list">
      <RecordTable v-if="rows.length" title="Services" :columns="['Service','Unit','Rate','Actions']" :rows="rows.map(serviceRow)">
        <template #actions="{row}">
          <button class="btn small secondary" :aria-label="row.toggle+' '+row.service.name" @click="open(row.service,true)">{{row.toggle}}</button>
        </template>
      </RecordTable>
      <div v-if="!rows.length" class="empty">
        <template v-if="query">No matching services. <button @click="query=''">Clear search</button></template>
        <template v-else>No {{archived?'archived':'active'}} services.</template>
      </div>
    </div>
    <details class="list panel">
      <summary class="cursor-pointer font-bold">Discount catalog</summary>
      <p>Reusable discounts for estimates, invoices and customer defaults.</p>
      <div class="bar" v-for="d in discountCatalog.filter(d=>d.active)" :key="d.id">
        <b>{{d.description}} · {{d.type==='fixed'?'$'+d.value:d.value+'%'}}</b>
        <button type="button" @click="discount.delete('/admin/catalog/discounts/'+d.id,{preserveScroll:true})">Retire</button>
      </div>
      <form class="bar" @submit.prevent="discount.post('/admin/catalog/discounts',{preserveScroll:true,onSuccess:()=>discount.reset()})">
        <label>Description<input required maxlength="120" v-model.trim="discount.description"></label>
        <label>Type<select v-model="discount.type"><option value="percent">Percent</option><option value="fixed">USD</option></select></label>
        <label>Value<input required inputmode="decimal" v-model.trim="discount.value"></label>
        <button class="btn small" :disabled="discount.processing">Add discount</button>
        <p role="alert" v-for="error in discount.errors">{{error}}</p>
      </form>
    </details>
    <dialog ref="dialog" aria-labelledby="editor-title" @cancel="busy && $event.preventDefault()">
      <form @submit.prevent="save">
        <div class="bar">
          <h2 id="editor-title">{{ changingStatus ? (current.active?'Archive service?':'Restore service?') : current?'Edit service':'Add service' }}</h2>
          <button type="button" :disabled="busy" aria-label="Close" @click="dialog.close()"><X :size="19"/></button>
        </div>
        <p v-if="changingStatus">
          <strong>{{current.name}}</strong> {{current.active?'will be hidden from':'will be available for'}} new estimates and invoices. Existing records stay unchanged.
        </p>
        <template v-else>
          <label>Service name<input ref="nameInput" v-model="form.name" name="name" maxlength="120" required></label>
          <label>Service code<input v-model="form.code" name="code" placeholder="DEV-WEB" maxlength="32" required></label>
          <div class="fields">
            <label>Billing unit<select name="unit" v-model="form.unit">
              <option v-for="(title,key) in units" :value="key" :key="key">{{title}}</option>
            </select></label>
            <label>Default rate (USD)<input name="rate" inputmode="decimal" placeholder="By quote" v-model="form.rate"></label>
          </div>
          <small>Leave the rate empty to price each job individually.</small>
          <label>Internal tax review note<textarea name="tax_note" v-model="form.tax_note" maxlength="500" rows="3"/></label>
          <small>These notes guide invoice review. They do not set a tax rate or exemption.</small>
        </template>
        <div role="alert" v-for="(error,key) in (changingStatus?availability.errors:form.errors)" :key="key">{{error}}</div>
        <div class="actions justify-end">
          <button type="button" :disabled="busy" @click="dialog.close()">Cancel</button>
          <button class="btn small" :disabled="busy">{{changingStatus ? (current.active?'Archive service':'Restore service') : 'Save service'}}</button>
        </div>
      </form>
    </dialog>
  </main>
</template>

<style scoped>
h1{font-size:clamp(2rem,5vw,3rem);margin:0}
h2{font-size:1.08rem;line-height:1.4;margin:.25rem 0;letter-spacing:-.02em}
.bar,.actions,[role=group]{display:flex;align-items:center;flex-wrap:wrap;gap:12px}
.bar{justify-content:space-between}
.actions{margin-top:0}
.tools{margin:24px 0 14px}
.search{position:relative;width:min(100%,320px)}
.search svg{position:absolute;left:12px;top:50%;transform:translateY(-50%)}
.search input[type=search]{padding-left:38px;margin:0}
[role=group]{gap:4px}
[role=group] button,.actions button:not(.btn){display:inline-flex;gap:6px;align-items:center;min-height:40px;padding:6px 10px;border-radius:8px;font-size:.88rem;font-weight:700;color:var(--text)}
[role=group] [aria-pressed=true],.actions button:not(.btn):hover,[role=status]{background:var(--sky);color:var(--sea)}
[role=status],.empty{padding:14px;border-radius:10px}
.list,dialog{border-radius:16px;background:var(--paper);color:var(--text);border:1px solid var(--line)}
.service{display:grid;grid-template-columns:minmax(0,1fr) auto auto;align-items:center;gap:24px;padding:20px;overflow-wrap:anywhere}
.service+.service{border-top:1px solid var(--line)}
.service small{display:block;line-height:1.5}
.code{color:var(--sea);font-weight:800;font-size:.73rem;letter-spacing:.07em}
.pricing{text-align:right;color:var(--ink);font-variant-numeric:tabular-nums}
dialog{margin:auto;width:min(94vw,520px);max-height:90dvh;padding:0}
dialog::backdrop{background:#061725ae}
dialog h2{font-size:1.45rem}
dialog form{border:0;gap:12px;grid-template-columns:minmax(0,1fr)}
.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
@media(max-width:1060px){
  .service{grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:16px}
  .service .actions{grid-column:1/-1;border-top:1px solid var(--line);padding-top:6px}
}
@media(max-width:480px){.fields{grid-template-columns:1fr}.service{grid-template-columns:minmax(0,1fr)}.pricing{text-align:left}}
</style>
