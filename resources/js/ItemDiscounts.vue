<script setup>
import {computed} from 'vue'
const props=defineProps(['line'])
const items=computed(()=>(props.line.discounts ?? []).filter(d=>d.scope==='item'))
const net=computed(()=> (props.line.value_cents ?? props.line.subtotal_cents) - items.value.reduce((n,d)=>n+d.amount_cents,0))
const usd=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
</script>
<template>
  <div v-if="items.length" class="adjustments">
    <div v-for="(item,i) in items" :key="i">
      {{item.description}}<template v-if="item.type==='percent'"> ({{item.value}}%)</template> · −{{usd.format(item.amount_cents/100)}}
    </div>
    <strong>Adjusted line total · {{usd.format(net/100)}}</strong>
  </div>
</template>
<style scoped>
.adjustments{margin-top:5px;font-size:.93em;color:var(--sea);overflow-wrap:anywhere}
.adjustments strong{color:var(--ink)}
</style>
