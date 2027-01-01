<script setup>
import {ref} from 'vue'
const props=defineProps(['form'])
const globalDefaults={
  requirements:'Provide approved content, brand assets and access to the systems needed for the work before kickoff.',
  blockers:'Delays in access, feedback or approvals may move the estimated completion date.',
}
const templates={
  'WordPress website':{
    scope:'Build a responsive WordPress website using the approved content. Review a working preview with the customer and publish after approval.',
    requirements:'Provide hosting and domain access, page copy and images.',
    milestones:[{title:'Website preview',days_from_start:3},{title:'Final review',days_from_start:5}],
  },
  'Custom integration':{
    scope:'Connect the agreed systems, verify data transfers in a test environment and demonstrate the integration before launch.',
    requirements:'Provide API documentation, sandbox access and sample records.',
    milestones:[{title:'Test connection',days_from_start:2},{title:'Integration demo',days_from_start:5}],
  },
}
const choice=ref('')
const dialog=ref(null)
function apply(){
  const t=templates[choice.value]
  Object.assign(props.form,{
    scope:t.scope, milestones:t.milestones.map(m=>({...m})),
    requirements:[globalDefaults.requirements,t.requirements].join('\n'),
    blockers:globalDefaults.blockers,
    terms:t.terms ?? props.form.terms,
  })
  dialog.value.close()
}
</script>
<template>
  <div class="picker">
    <label>Project template<select v-model="choice"><option value="">Choose a template (optional)</option><option v-for="(_,key) in templates" :key="key">{{key}}</option></select></label>
    <button type="button" class="btn small secondary" :disabled="!choice" @click="dialog.showModal()">Apply template</button>
    <dialog ref="dialog" aria-label="Confirm template">
      <template v-if="choice">
        <h3>{{choice}}</h3>
        <p>This replaces the scope, milestones, customer requirements and blockers. Prices, discounts, dates and payment terms stay unchanged.</p>
        <p>{{templates[choice].scope}}</p>
        <p v-for="m in templates[choice].milestones">Day {{m.days_from_start}} · {{m.title}}</p>
        <p>{{globalDefaults.requirements}} {{templates[choice].requirements}}</p>
        <p>{{globalDefaults.blockers}}</p>
        <div class="picker"><button type="button" class="btn small secondary" @click="dialog.close()">Cancel</button>
        <button type="button" class="btn small" @click="apply">Replace details</button></div>
      </template>
    </dialog>
  </div>
</template>
<style scoped>
.picker{display:flex;align-items:end;gap:12px;flex-wrap:wrap}
label{flex:1 1 240px;min-width:0}
dialog{margin:auto;width:min(92vw,560px);max-height:85dvh;padding:24px;background:var(--paper);color:var(--ink);border-radius:16px}
dialog::backdrop{background:#08153488}
h3{font-size:1.3rem;font-weight:bold}
p{margin:12px 0}
</style>
