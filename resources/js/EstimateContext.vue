<script setup>
defineProps(['offer'])
const rows = text => (text ?? '').split(/\r?\n/).filter(line=>line.trim())
</script>
<template>
  <div class="project-details">
    <h3>Scope of work</h3>
    <p>{{offer.scope}}</p>
    <dl v-if="offer.estimated_start || offer.due_date">
      <div v-if="offer.estimated_start"><dt>Estimated start</dt><dd>{{offer.estimated_start}}</dd></div>
      <div v-if="offer.due_date"><dt>Estimated completion</dt><dd>{{offer.due_date}}</dd></div>
    </dl>
    <template v-if="offer.milestones?.length">
      <h3>Milestones <small>Calendar days from project start</small></h3>
      <ol>
        <li v-for="(m,i) in offer.milestones" :key="i"><span><strong>Milestone {{i+1}}</strong> · {{m.title}}</span><b>Day {{m.days_from_start}}</b></li>
      </ol>
    </template>
    <template v-for="(label,key) in {requirements:'Customer requirements',blockers:'Potential blockers'}" :key="key">
      <template v-if="offer[key]?.trim()">
        <h3>{{label}}</h3>
        <ul><li v-for="(line,i) in rows(offer[key])" :key="i">{{line}}</li></ul>
      </template>
    </template>
  </div>
</template>
<style scoped>
.project-details{overflow-wrap:anywhere;line-height:1.55}
h3{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:4px 12px;margin:12px 0 0;padding:9px 10px;background:var(--wash);font-size:.95rem;font-weight:700;color:var(--ink)}
small{font-weight:500}
p,ul,ol,dl,dd{margin:0;padding:0}
p,li,dl div{padding:10px;border-bottom:1px solid var(--line)}
p{white-space:pre-wrap}
li,dl div{display:flex;flex-wrap:wrap;justify-content:space-between;gap:4px 12px}
b,dd{font-weight:650;font-variant-numeric:tabular-nums;white-space:nowrap}
</style>
