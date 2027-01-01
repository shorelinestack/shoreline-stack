<script setup>
import {computed} from 'vue'
const props=defineProps(['offer','admin'])
const usd=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
const money=cents=>usd.format(cents/100)
const lines=computed(()=>props.offer.lines?.length ? props.offer.lines : [
  {name:'Fixed price',quantity:1,rate_cents:props.offer.amount_cents,value_cents:props.offer.amount_cents}
])
const deductions=computed(()=>lines.value.flatMap(l=>(l.discounts??[]).map(d=>({...d,item:d.scope==='item'?l.name:null}))))
</script>
<template>
  <div class="quote">
    <table data-testid="service-breakdown" aria-label="Estimate line items">
      <thead><tr><th>Service</th><th>Qty</th><th>Unit price</th><th>Amount</th></tr></thead>
      <tbody>
        <tr v-for="(line,i) in lines" :key="i">
          <td><b>{{line.name}}</b><small v-if="line.description">{{line.description}}</small></td>
          <td>{{line.quantity}}{{line.unit==='hour'?' hr':line.unit==='month'?' mo':''}}</td>
          <td>{{money(line.rate_cents)}}</td>
          <td>{{money(line.value_cents ?? line.subtotal_cents)}}</td>
        </tr>
        <tr v-if="deductions.length"><th colspan="3">Subtotal</th><td>{{money(lines.reduce((n,l)=>n+l.value_cents,0))}}</td></tr>
        <tr v-for="(d,i) in deductions" :key="'discount'+i" class="deduction">
          <td colspan="3">{{d.description}} {{d.type==='percent'?'('+d.value+'%)':''}} {{d.item?' · '+d.item:''}}</td>
          <td>−{{money(d.amount_cents)}}</td>
        </tr>
      </tbody>
      <tfoot><tr><th colspan="3">Total before tax</th><td>{{money(offer.amount_cents)}}</td></tr></tfoot>
    </table>
    <div class="terms"><strong>Payment terms</strong><p>{{offer.terms}}</p></div>
    <p><strong>Estimated completion</strong> · {{offer.due_date}}</p>
    <details :open="admin">
      <summary>View project details</summary>
      <p><strong>Scope of work</strong><br>{{offer.scope}}</p>
      <p v-if="offer.estimated_start"><strong>Estimated start</strong> · {{offer.estimated_start}}</p>
      <p v-if="offer.milestones?.length"><strong>Milestones · calendar days from project start</strong></p>
      <p v-for="m in offer.milestones">Day {{m.days_from_start}} · {{m.title}}</p>
      <p v-if="offer.requirements"><strong>Customer requirements</strong><br>{{offer.requirements}}</p>
      <p v-if="offer.blockers"><strong>Potential blockers</strong><br>{{offer.blockers}}</p>
    </details>
  </div>
</template>
<style scoped>
.quote{min-width:0;container-type:inline-size;font-size:15px;overflow-wrap:anywhere}
table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
th,td{padding:12px 6px;text-align:right;border-bottom:1px solid var(--line);vertical-align:top}
th:first-child,td:first-child{text-align:left}
thead{background:var(--wash);font-size:.9em}
small{display:block;margin-top:3px}
tfoot{font-weight:700;font-size:1.1em}
tfoot>* >*{border-bottom:none;border-top:2px solid var(--line)}
.deduction,summary{color:var(--sea);font-weight:600}
summary{cursor:pointer;margin:10px 0}
.terms{border-left:4px solid var(--sea);border-radius:8px;padding:12px;background:var(--wash);margin:6px 0 12px}
p{white-space:pre-wrap;margin-top:4px}
@container(max-width:480px){table{font-size:12px}th,td{padding:9px 3px}td:first-child{width:36%}}
</style>
