<script setup>
import {ref} from 'vue'
import {Link} from '@inertiajs/vue3'
import ServiceBreakdown from './ServiceBreakdown.vue'
import EstimateSummary from './EstimateSummary.vue'
const props=defineProps(['offer','restore'])
const dialog=ref(null)
const url=v=>'/work/estimates/create?customer='+props.offer.user_id+'&revision='+props.offer.id+'&restore='+v+(props.offer.inquiry_id?'&inquiry='+props.offer.inquiry_id:'')
</script>
<template>
  <button v-if="offer.versions?.length>1" type="button" class="history-link" @click="dialog.showModal()">Version history</button>
  <dialog ref="dialog" aria-label="Version history">
    <header><strong>Estimate #{{offer.id}} · Version history</strong><button class="btn small secondary" @click="dialog.close()">Close</button></header>
    <details v-for="v in [...(offer.versions??[])].reverse()" :key="v.version">
      <summary>v{{v.version}} · {{v.version===offer.current_version?'Current':'Superseded'}} · {{v.snapshot.title}}</summary>
      <p>{{v.snapshot.scope}}</p>
      <p>Target {{v.snapshot.due_date}}</p>
      <ServiceBreakdown :lines="v.snapshot.lines"/>
      <EstimateSummary :offer="v.snapshot"/>
      <p v-if="v.change_request">Requested changes · {{v.change_request}}</p>
      <p v-for="entry in v.declines">Declined · {{entry.reason || 'No reason provided'}}</p>
      <Link v-if="restore && v.version<offer.current_version" class="btn small" :href="url(v.version)">Restore v{{v.version}} as draft</Link>
    </details>
  </dialog>
</template>
<style scoped>
.history-link{color:var(--sea);font-size:.9rem;font-weight:700}
dialog{margin:auto;width:min(94vw,680px);max-height:85dvh;overflow:auto;background:var(--paper);color:var(--ink);padding:22px;border-radius:16px;overflow-wrap:anywhere}
dialog::backdrop{background:#061b3c88}
header{display:flex;align-items:center;justify-content:space-between;gap:12px}
details{border-top:1px solid var(--line);padding:14px 0;margin-top:12px}
summary{font-weight:700;cursor:pointer}
p{white-space:pre-wrap;margin:12px 0}
</style>
