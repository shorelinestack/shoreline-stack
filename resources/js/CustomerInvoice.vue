<script setup>
import ItemDiscounts from './ItemDiscounts.vue'
import {computed} from 'vue'
import {Link} from '@inertiajs/vue3'
import DocumentActivity from './DocumentActivity.vue'
import EstimateContext from './EstimateContext.vue'

const props=defineProps(['invoice','offers','estimateUrl','date'])
const usd=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
const money=cents=>usd.format(cents/100)
const lines=computed(()=>props.invoice.lines ?? [])
const covered=computed(()=>!!props.invoice.recorded_at)
const linked=computed(()=>{
  const ids=new Set([props.invoice.estimate_id,...lines.value.map(l=>l.estimate_id)].map(Number))
  return props.offers.filter(e=>ids.has(e.id))
})
const adjustments=computed(()=>{
  const rows=[]
  const bill=props.invoice
  if(bill.warranty_cents) rows.push(['90-day warranty credit',bill.warranty_cents])
  for(const line of lines.value) {
    for(const d of line.discounts ?? []) {
      if(d.scope==='item') continue
      const rate=d.type==='percent'?' ('+d.value+'%)':''
      const source=d.scope==='estimate' && line.estimate_id?' · Estimate #'+line.estimate_id:''
      rows.push([d.description+rate+source,d.amount_cents])
    }
  }
  if(bill.credit_cents) rows.push([bill.credit_label || 'Credit',bill.credit_cents])
  return rows
})
const units={hour:'hour',month:'month',fixed:'item'}
const itemSavings=computed(()=>lines.value.reduce((n,line)=>n+(line.discounts ?? [])
  .reduce((sum,d)=>sum+(d.scope==='item'?d.amount_cents:0),0),0))
</script>
<template>
  <article class="bill" :data-testid="covered?'warranty-invoices':'customer-invoice'">
    <div class="spread">
      <strong>{{invoice.reference}}</strong>
      <span class="state">{{covered?'No charge':invoice.paid_at?'Paid':'Unpaid'}}</span>
    </div>
    <h3>{{invoice.label}}</h3>
    <small v-if="covered">Recorded {{date(invoice.recorded_at)}}</small>
    <small v-else-if="invoice.created_at">Issued {{date(invoice.created_at)}}</small>
    <div class="spread balance">
      <strong>Amount due · {{money(covered || invoice.paid_at ? 0 : invoice.amount_cents)}}</strong>
      <a v-if="!covered && invoice.invoice_url" :class="{'btn small':!invoice.paid_at}"
        :href="invoice.invoice_url" target="_blank" rel="noopener noreferrer">{{invoice.paid_at?'View invoice':'Pay invoice'}}</a>
    </div>
    <table data-testid="service-breakdown" aria-label="Invoice line items">
      <thead><tr><th>Service</th><th>Amount</th></tr></thead>
      <tbody>
        <tr v-for="(line,i) in lines" :key="i">
          <td><b>{{line.name}}</b>
            <small v-if="line.description">{{line.description}}</small>
            <small>{{line.quantity}} {{units[line.unit] || 'item'}}{{Number(line.quantity)===1?'':'s'}} × {{money(line.rate_cents)}}<template v-if="line.estimate_id"> · Estimate #{{line.estimate_id}}</template></small>
            <small v-if="line.warranty">Covered by warranty</small>
            <ItemDiscounts :line="line"/>
          </td>
          <td>{{money(line.value_cents ?? line.subtotal_cents)}}</td>
        </tr>
        <tr v-if="!lines.length"><td>{{invoice.label}}</td><td>{{money(invoice.gross_cents ?? invoice.amount_cents-(invoice.tax_cents ?? 0))}}</td></tr>
        <tr v-if="(adjustments.length || itemSavings) && invoice.gross_cents!=null"><th>Original subtotal</th><td>{{money(invoice.gross_cents)}}</td></tr>
        <tr v-if="itemSavings && invoice.gross_cents!=null"><th>After item discounts</th><td>{{money(invoice.gross_cents-itemSavings)}}</td></tr>
        <tr v-for="([label,cents],i) in adjustments" :key="'credit'+i" class="credit"><td>{{label}}</td><td>−{{money(cents)}}</td></tr>
        <tr v-if="invoice.tax_cents!=null"><td>Sales tax {{invoice.tax_jurisdiction}}</td><td>{{money(invoice.tax_cents)}}</td></tr>
      </tbody>
      <tfoot><tr><th>Invoice total</th><td>{{money(invoice.amount_cents)}}</td></tr></tfoot>
    </table>
    <p v-if="invoice.paid_at">Paid {{money(invoice.amount_cents)}} on {{date(invoice.paid_at)}}</p>
    <div class="spread">
      <a :href="'/work/invoices/'+(covered?'covered':'issued')+'/'+invoice.id+'/print'" target="_blank" rel="noopener">{{invoice.paid_at?'Print receipt':'Print invoice'}} ↗</a>
      <DocumentActivity :invoice="invoice"/>
    </div>
    <details v-for="offer in linked" :key="offer.id">
      <summary>Estimate #{{offer.id}} · {{offer.title}}</summary>
      <p><strong>Payment terms</strong><br>{{offer.terms}}</p>
      <EstimateContext :offer="offer"/>
      <Link :href="estimateUrl(offer.id)">View estimate →</Link>
    </details>
  </article>
</template>
<style scoped>
.bill{min-width:0;overflow-wrap:anywhere;font-size:15px}
.spread{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px}
.state,.balance{background:var(--wash);border-radius:10px;padding:6px 12px;font-weight:700}
.balance{padding:14px;margin:16px 0;font-size:1.15rem}
h3{margin:8px 0;font-size:1.4rem}
small{display:block;margin-top:3px}
table{width:100%;border-collapse:collapse;margin:12px 0;font-variant-numeric:tabular-nums}
td,th{padding:10px 4px;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}
td:last-child,th:last-child{text-align:right;white-space:nowrap}
.credit,summary{color:var(--sea);font-weight:650}
tfoot{font-size:1.1em;font-weight:750}
details{border-top:1px solid var(--line);margin-top:14px;padding-top:12px}
summary{cursor:pointer}
p{white-space:pre-wrap;margin:8px 0}
</style>
