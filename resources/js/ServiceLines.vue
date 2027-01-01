<script setup>
import DiscountEditor from './DiscountEditor.vue'
import {preset,pricing} from './discounts'
import { computed, nextTick, ref, watch } from 'vue'
import { Plus, Trash2 } from 'lucide-vue-next'

const props = defineProps({step:Number,estimates:{type:Array,default:()=>[]}, catalog: {type:Array, default:()=>[]}, form: {type:Object, required:true}, invoice:Boolean})
const emit = defineEmits(['changed'])
const panel = ref(null)
const addButton = ref(null)
const services = computed(() => new Map(props.catalog.map(item => [Number(item.id),item])))
const unitLabels = {hour:'Hours', fixed:'Quantity', month:'Months'}
const usd = new Intl.NumberFormat('en-US', {style:'currency',currency:'USD'})
const format = cents => (cents / 100).toFixed(2)
let manual = ''

const hourly = line => services.value.get(line.service_id)?.unit === 'hour'
function lineValue(line) {
  const rate = /^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/.exec(line.rate)
  const quantity = /^([0-9]{1,3})(?:\.([0-9]{1,2}))?$/.exec(line.quantity)
  if (!rate || !quantity || !services.value.has(line.service_id)
      || (!hourly(line) && !Number.isInteger(line.quantity)) || line.quantity <= 0 || line.quantity > 999) return null
  const cents = Number(rate[1]) * 100 + Number((rate[2] ?? '').padEnd(2, '0'))
  const hundredths = Number(quantity[1]) * 100 + Number((quantity[2] ?? '').padEnd(2,'0'))
  // Round half up on each service before totaling or waiving a charge.
  return Math.floor((cents * hundredths + 50) / 100) || null
}
const gross = computed(() => {
  const parts = props.form.lines.map(lineValue)
  return parts.includes(null) ? null : parts.reduce((a,b)=>a+b,0)
})
const warrantyCredit = computed(() => props.form.lines.reduce((sum,line)=>sum+(line.warranty ? lineValue(line) ?? 0 : 0),0))
const prices = computed(()=>pricing(props.form.lines,lineValue))
const available = computed(() => gross.value == null ? null : prices.value.net)
const credit = computed(() => {
  if (!props.invoice || !props.form.credit_amount) return 0
  const parts = /^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/.exec(props.form.credit_amount)
  return parts ? Number(parts[1])*100 + Number((parts[2] ?? '').padEnd(2,'0')) : null
})
const total = computed(() => {
  if (available.value == null || credit.value == null || credit.value > available.value) return null
  return available.value - credit.value
})
const percent = ref('')
function applyDiscount() {
  if (!available.value || !validPercent.value) return
  const points = Math.round(Number(percent.value) * 100)
  props.form.credit_amount = format(Number((BigInt(available.value) * BigInt(points) + 5000n) / 10000n))
  if (!props.form.credit_label.trim()) props.form.credit_label = 'Discount'
  emit('changed')
}
const validPercent = computed(() => /^\d{1,3}(?:\.\d{1,2})?$/.test(percent.value) && Number(percent.value)>0 && Number(percent.value)<=100)
function fullCredit() {
  props.form.credit_amount = format(available.value)
  if (!props.form.credit_label.trim()) props.form.credit_label = 'Courtesy credit'
  emit('changed')
}
watch(total, cents => {
  if (props.form.lines.length) props.form.amount = cents == null ? '' : format(cents)
})

const itemTotals=computed(()=>props.form.lines.map((line,index)=>{
  const rows=prices.value.rows.filter(r=>r.index===index && r.d.scope==='item')
  if(!rows.length) return null
  if(lineValue(line)==null || rows.some(r=>r.invalid)) return 'Check item discount'
  return usd.format((lineValue(line)-rows.reduce((n,r)=>n+r.amount,0))/100)
}))
const savings=computed(()=>gross.value==null || available.value==null ? null : gross.value-warrantyCredit.value-available.value)
defineExpose({gross,prices})
async function addDiscount() {
  if(!props.form.lines.length) fixedPrice()
  const line=props.form.lines[0]
  line.discounts ??= []
  line.discounts.push(preset())
  await nextTick()
  const reasons=panel.value?.querySelectorAll('#edit-panel-3 .entry label:first-child input')
  reasons?.item(reasons.length-1)?.focus()
}
function fixedPrice() {
  manual = props.form.amount
  props.form.lines.push({service_id:0,quantity:1,rate:manual,description:'',discounts:[]})
}
async function add() {
  if (!props.form.lines.length) manual = props.form.amount
  props.form.lines.push({...(props.estimates.length ? {estimate_id:props.estimates[0].id} : {}),service_id:'', quantity:1, rate:'', description:'', ...(props.invoice ? {warranty:false} : {})})
  emit('changed')
  await nextTick()
  panel.value?.querySelectorAll('select[name$=".service_id"]').item(props.form.lines.length - 1)?.focus()
}
async function remove(index) {
  const removed = props.form.lines.splice(index,1)[0]
  for(const d of removed.discounts ?? []) {
    const target = d.scope==='document' ? props.form.lines[0] : d.scope==='estimate' ?
      props.form.lines.find(l=>l.estimate_id===removed.estimate_id) : null
    if(target) (target.discounts ??= []).push(d)
  }
  if (!props.form.lines.length) {
    props.form.amount = manual
    if (props.invoice) {
      props.form.credit_label = ''
      props.form.credit_amount = ''
    }
  }
  emit('changed')
  await nextTick()
  const next = panel.value?.querySelectorAll('select[name$=".service_id"]').item(index) ?? addButton.value
  next?.focus()
}
function select(line, value) {
  line.service_id = Number(value)
  if (props.invoice) line.warranty = false
  const rate = services.value.get(line.service_id)?.rate_cents
  line.rate = rate == null ? '' : format(rate)
  emit('changed')
}
</script>

<template>
  <div v-if="catalog.length || form.lines.length" ref="panel" class="service-lines" :class="{sections:!invoice}">
    <section v-show="invoice || step===2" v-bind="invoice?{}:{role:'tabpanel',id:'edit-panel-2','aria-labelledby':'edit-tab-2','data-step':2}" :class="{block:!invoice,flat:invoice}">
    <div class="spread">
      <strong v-if="invoice">Services</strong><h2 v-else>Services</h2>
      <button ref="addButton" type="button" class="add" :disabled="form.processing || form.lines.length >= 25" @click="add">
        <Plus :size="16" aria-hidden="true"/> Add service
      </button>
    </div>
    <label v-if="!form.lines.length && !invoice">Fixed price (USD)<input name="amount" v-model="form.amount" inputmode="decimal" placeholder="0.00"></label>
    <small v-else-if="form.lines.length">Rates apply only to this document. Remove all services to enter a single amount.</small>
    <fieldset :class="{compact:!invoice}" v-for="(line,index) in form.lines" :key="index" :disabled="form.processing">
      <legend class="sr-only">Service {{index+1}}</legend>
      <div class="spread">
        <strong>Item {{index+1}}</strong>
        <button type="button" class="remove" :aria-label="'Remove service '+(index+1)" @click="remove(index)">
          <Trash2 :size="15" aria-hidden="true"/> Remove
        </button>
      </div>
      <label v-if="estimates.length>1">Estimate
        <select v-model="line.estimate_id" required>
          <option v-for="e in estimates" :key="e.id" :value="e.id">#{{e.id}} · {{e.title}}</option>
        </select>
      </label>
      <label class="service">Service
        <select :name="'lines.'+index+'.service_id'" :value="line.service_id" required @change="select(line,$event.target.value)">
          <option disabled value="">Choose a service</option>
          <option v-for="item in catalog" :key="item.id" :value="item.id">{{ item.code }} · {{ item.name }}</option>
        </select>
      </label>
      <small v-if="line.service_id && !services.has(line.service_id)" role="alert">Choose an active service.</small>
      <div class="numbers">
        <label>Unit price (USD)
          <input :name="'lines.'+index+'.rate'" v-model.trim="line.rate" inputmode="decimal" required
                 pattern="(?!0+(?:[.]0+)?$)[0-9]{1,8}(?:[.][0-9]{1,2})?" title="Enter a positive USD price with up to two decimal places." placeholder="0.00">
        </label>
        <label>{{ unitLabels[services.get(line.service_id)?.unit] || 'Quantity' }}
          <input type="number" :min="hourly(line)?'0.01':'1'" max="999" :step="hourly(line)?'0.01':'1'" required :name="'lines.'+index+'.quantity'" v-model.number="line.quantity">
        </label>
      </div>
      <label v-if="invoice && hourly(line)" class="warranty">
        <input type="checkbox" style="width:auto;margin:0" :name="'lines.'+index+'.warranty'" v-model="line.warranty" @change="emit('changed')">
        90-day warranty
      </label>
      <label class="description">{{invoice ? 'Customer description (optional)' : 'Description'}}
        <input :name="'lines.'+index+'.description'" v-model="line.description" maxlength="250">
      </label>
      <small v-if="services.get(line.service_id)?.tax_note" class="tax-note"><b>Private tax note</b> · {{ services.get(line.service_id).tax_note }}</small>
      <strong class="subtotal"><span v-if="!invoice">Total</span>{{lineValue(line) == null ? '—' : usd.format(lineValue(line)/100)}}</strong>
      <small v-if="line.warranty && lineValue(line)">Covered value {{usd.format(lineValue(line)/100)}} · {{line.quantity}} {{line.quantity === 1 ? 'hour' : 'hours'}} · $0.00 due</small>
      <DiscountEditor :line="line" scope="item" label="Item discount"/>
      <div v-if="!invoice && itemTotals[index]" class="spread"><strong>Adjusted line total</strong><strong>{{itemTotals[index]}}</strong></div>
      <DiscountEditor :line="line" scope="estimate" :label="'Estimate #'+line.estimate_id+' discount'"/>
    </fieldset>
    </section>
    <section v-show="invoice || step===3" v-bind="invoice?{}:{role:'tabpanel',id:'edit-panel-3','aria-labelledby':'edit-tab-3','data-step':3}" :class="{block:!invoice,flat:invoice}">
    <template v-if="!invoice">
      <div class="spread">
        <h2>Discounts</h2>
        <button type="button" class="add" :disabled="form.processing" @click="addDiscount">
          <Plus :size="16" aria-hidden="true"/> Add discount
        </button>
      </div>
      <small>Apply discounts to the entire estimate here. Edit individual item discounts in Services.</small>
      <small v-if="form.lines.length && gross==null">Set the service price in Services to calculate savings.</small>
    </template>
    <DiscountEditor v-if="form.lines.length" :line="form.lines[0]" scope="document" :external-add="!invoice" :label="invoice?'Invoice discount':'Estimate discount'"/>
    <small v-if="prices.rows.length">Item discounts apply first. Each percentage at the same level uses the same starting amount.</small>
    <template v-if="invoice && form.lines.length">
      <div class="spread">
        <strong>Optional credit</strong>
        <button type="button" :disabled="!available || form.processing" @click="fullCredit">Apply full credit</button>
      </div>
      <div class="numbers">
        <label>Discount (%)<input v-model.trim="percent" inputmode="decimal" placeholder="10"></label>
        <button type="button" :disabled="!available || !validPercent || form.processing" @click="applyDiscount">Apply discount</button>
        <button type="button" :disabled="form.processing" @click="form.credit_amount=''; form.credit_label=''; percent=''; emit('changed')">Clear credit</button>
      </div>
      <small>Applying a percentage replaces the credit with a fixed dollar amount after warranty coverage. Reapply after editing services.</small>
      <div class="numbers">
        <label>Coupon or reason<input v-model="form.credit_label" name="credit_label" maxlength="100" :required="!!credit" placeholder="Courtesy credit"></label>
        <label>Credit (USD)<input v-model.trim="form.credit_amount" name="credit_amount" inputmode="decimal" pattern="[0-9]{1,8}(?:[.][0-9]{1,2})?" :required="!!form.credit_label.trim()" placeholder="0.00"></label>
      </div>
      <small v-if="credit == null || (available != null && credit > available)" role="alert">Enter a credit up to the remaining amount after warranty coverage.</small>
      <small v-else-if="form.credit_label.trim() && !credit">Enter a positive amount or clear the credit reason.</small>
      <small v-else-if="!form.credit_label.trim() && credit">Enter the coupon or credit reason to show on the invoice.</small>
    </template>
    <div v-if="form.lines.length && (invoice || prices.rows.length)" class="totals" aria-live="polite">
      <template v-if="invoice || prices.rows.length">
        <div class="spread"><span>Original subtotal</span><b>{{gross == null ? '—' : usd.format(gross/100)}}</b></div>
        <div class="spread" v-if="warrantyCredit"><span>90-day warranty credit</span><b>−{{usd.format(warrantyCredit/100)}}</b></div>
        <div class="spread" v-for="row in prices.rows"><span><template v-if="!invoice && row.d.scope==='item'">Item {{row.index+1}} · </template>{{row.d.description || 'Discount'}}</span><b>{{row.invalid?'Check discount amount':'−'+usd.format(row.amount/100)}}</b></div>
        <div v-if="!invoice && savings!=null" class="spread"><strong>Total savings</strong><strong>{{usd.format(savings/100)}}</strong></div>
        <div class="spread" v-if="credit"><span>{{form.credit_label || 'Credit'}}</span><b>−{{usd.format(credit/100)}}</b></div>
      </template>
      <div class="spread">
        <strong>{{ invoice ? 'Balance before tax' : 'Before tax' }}</strong>
        <strong>{{ total == null ? '—' : usd.format(total/100) }}</strong>
      </div>
    </div>
    </section>
  </div>
</template>

<style scoped>
.service-lines,fieldset{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;min-width:0}
.service-lines{padding:12px;border-radius:12px;background:var(--wash)}
fieldset{border:1px solid var(--line);background:var(--paper);border-radius:10px;padding:12px}
.spread{display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap}
button{display:inline-flex;align-items:center;gap:4px;font-size:14px;min-height:34px}
button:disabled{opacity:.55;cursor:default}
.remove{font-size:13px}
.numbers{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(110px,100%),1fr));gap:10px;align-items:end}
label,input,select{min-width:0;max-width:100%;font-size:14px}
.subtotal{text-align:right}
.totals{display:grid;gap:4px;font-variant-numeric:tabular-nums}
.warranty{display:flex;align-items:center;gap:8px;cursor:pointer}
.service-lines{container-type:inline-size}
.compact{grid-template-columns:minmax(0,1fr) 145px 120px;align-items:end}
.compact>*{grid-column:1/-1}
.compact .numbers{display:contents}
.compact .service{grid-column:1}
.compact label input,.compact label select{height:42px;margin-top:4px}
.compact .description{grid-column:1/3}
.compact .subtotal{grid-column:3;align-self:center;display:grid;gap:5px;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
.compact .subtotal span{font-size:14px;font-weight:500}
.compact .tax-note,.compact [role=alert]{order:1}
@container (max-width:520px){
  .compact{grid-template-columns:minmax(0,1fr) minmax(90px,0.7fr)}
  .compact .service{grid-column:1/-1}
  .compact .description{grid-column:1}
  .compact .subtotal{grid-column:2}
}
.flat{display:contents}
.service-lines.sections{padding:0;background:none;gap:18px}
.block{display:grid;gap:14px;min-width:0;grid-template-columns:minmax(0,1fr);padding:clamp(16px,3vw,26px);background:var(--paper);border:1px solid var(--line);border-radius:16px}
.block h2{font-size:1.25rem;font-weight:700;color:var(--ink)}
</style>
