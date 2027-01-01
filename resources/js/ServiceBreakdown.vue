<script setup>
import ItemDiscounts from './ItemDiscounts.vue'
import {computed} from 'vue'
const props = defineProps({lines:Array, invoice:Object, title:{type:String,default:'Services'}})
const usd = new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
const units = {month:'month',hour:'hour',fixed:'item'}
const gross = computed(() => props.invoice?.gross_cents ?? props.lines.reduce((sum,line)=>sum+Number(line.value_cents ?? line.subtotal_cents),0))
const deductions = computed(()=>props.lines.flatMap(l=>(l.discounts ?? []).map(d=>({...d,service:d.scope==='estimate'?'Estimate #'+l.estimate_id:null}))))
const itemSavings = computed(()=>deductions.value.reduce((sum,d)=>sum+(d.scope==='item'?d.amount_cents:0),0))
const savings = computed(()=>deductions.value.reduce((sum,d)=>sum+d.amount_cents,0))
const warranty = computed(() => props.invoice?.warranty_cents ?? props.lines.reduce((sum,line)=>sum+(line.warranty ? Number(line.value_cents) : 0),0))
</script>

<template>
  <div v-if="lines?.length" data-testid="service-breakdown" class="breakdown">
    <strong>{{title}}</strong>
    <ul>
      <li v-for="(line,index) in lines" :key="index">
        <div>
          <b>{{line.name}}</b><small v-if="line.estimate_id">Estimate #{{line.estimate_id}}</small>
          <small v-if="line.description">{{line.description}}</small>
          <small>{{line.quantity}} {{units[line.unit]}}{{Number(line.quantity)===1?'':'s'}} × {{usd.format(line.rate_cents/100)}}</small>
          <ItemDiscounts :line="line"/>
          <small class="warranty" v-if="line.warranty">90-day warranty · Covered value {{usd.format(line.value_cents/100)}}</small>
        </div>
        <strong>{{usd.format((line.value_cents ?? line.subtotal_cents)/100)}}</strong>
      </li>
    </ul>
    <dl v-if="savings || (invoice && (warranty || invoice.credit_cents))">
      <div><dt>Original subtotal</dt><dd>{{usd.format(gross/100)}}</dd></div>
      <div v-if="itemSavings"><dt>After item discounts</dt><dd>{{usd.format((gross-itemSavings)/100)}}</dd></div>
      <div v-if="warranty" class="warranty"><dt>90-day warranty credit</dt><dd>−{{usd.format(warranty/100)}}</dd></div>
      <div v-for="d in deductions.filter(d=>d.scope!=='item')" class="warranty"><dt>{{d.description}} {{d.type==='percent'?'('+d.value+'%)':''}} {{d.service?' · '+d.service:''}}</dt><dd>−{{usd.format(d.amount_cents/100)}}</dd></div>
      <div v-if="invoice?.credit_cents" class="warranty"><dt>{{invoice.credit_label || 'Credit'}}</dt><dd>−{{usd.format(invoice.credit_cents/100)}}</dd></div>
      <div v-if="invoice"><dt>Balance before tax</dt><dd>{{usd.format((gross-warranty-savings-(invoice.credit_cents ?? 0))/100)}}</dd></div>
    </dl>
  </div>
</template>

<style scoped>
.breakdown{width:100%;margin:12px 0;font-size:14px;overflow-wrap:anywhere}
li{display:flex;align-items:baseline;justify-content:space-between;gap:8px;flex-wrap:wrap;border-bottom:1px solid var(--line);padding:10px 0}
li strong{margin-left:auto;font-variant-numeric:tabular-nums}
.warranty{font-weight:700;color:var(--sea)}
dl{display:grid;gap:4px;background:var(--wash);padding:12px;border-radius:10px;margin-top:10px}
dl div{display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px}
dd{font-weight:700;font-variant-numeric:tabular-nums}
</style>
