<script setup>
defineProps(['offer'])
const usd=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
</script>
<template>
  <div class="schedule" v-if="offer.estimated_start || offer.requirements || offer.blockers || offer.milestones?.length">
    <p v-if="offer.estimated_start"><strong>Estimated start</strong> · {{offer.estimated_start}}</p>
    <p v-if="offer.requirements"><strong>Customer requirements</strong><br>{{offer.requirements}}</p>
    <p v-if="offer.blockers"><strong>Potential blockers</strong><br>{{offer.blockers}}</p>
    <template v-if="offer.milestones?.length">
      <strong>Milestones · calendar days from project start</strong>
      <p v-for="m in offer.milestones">Day {{m.days_from_start}} · {{m.title}}</p>
    </template>
  </div>
  <div class="total"><strong>Total before tax</strong><strong>{{usd.format(offer.amount_cents/100)}}</strong></div>
  <div class="terms"><strong>Payment terms</strong><p>{{offer.terms}}</p></div>
</template>
<style scoped>
.schedule{display:grid;gap:6px;margin:16px 0}
.total{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;border-top:2px solid var(--line);padding:14px 0;font-size:1.15rem}
.terms{border-left:4px solid var(--sea);border-radius:8px;padding:16px;background:var(--wash);margin-bottom:12px}
.terms strong{color:var(--sea)}
p{white-space:pre-wrap;overflow-wrap:anywhere;margin-top:4px}
</style>
