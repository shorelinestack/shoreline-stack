<script setup>
defineProps(['offer'])
const usd=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
</script>
<template>
  <div class="total"><strong>Total before tax</strong><strong>{{usd.format(offer.amount_cents/100)}}</strong></div>
  <div class="terms"><strong>Payment terms</strong><p>{{offer.terms}}</p></div>
</template>
<style scoped>
.total{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;border-top:2px solid var(--line);padding:14px 0;font-size:1.15rem}
.terms{border-left:4px solid var(--sea);border-radius:8px;padding:16px;background:var(--wash);margin-bottom:12px}
.terms strong{color:var(--sea)}
p{white-space:pre-wrap;overflow-wrap:anywhere;margin-top:4px}
</style>
