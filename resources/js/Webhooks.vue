<script setup>
import RecordTable from './RecordTable.vue'
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
const page=usePage()
const list=computed(()=>{
  const url=new URL(page.url,location.origin)
  url.searchParams.delete('event')
  return url.pathname+url.search
})
const selected=computed(()=>props.records.data.filter(e=>String(e.id)===new URL(page.url,location.origin).searchParams.get('event')))
const rows=computed(()=>props.records.data.map(e=>({href:list.value+(list.value.includes('?')?'&':'?')+'event='+e.id,cells:[e.event_type,e.provider,e.status,new Date(e.created_at).toLocaleString()],note:e.environment})))
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import {ref} from 'vue'
const props=defineProps(['records','providers','filters','days'])
const provider=ref(props.filters.provider || '')
const status=ref(props.filters.status || '')
const retry=useForm({})
function review(event) {
  if (window.confirm('Have you checked this event in Stripe? Marking it reviewed does not change any invoice or issue a refund.')) {
    retry.post('/admin/webhooks/'+event.id+'/review',{preserveScroll:true})
  }
}
const filter=()=>router.get('/admin/webhooks',{provider:provider.value||undefined,status:status.value||undefined})
</script>
<template>
  <Head title="Webhook inbox"/>
  <main class="wrap py-10">
    <Link href="/admin/settings">← Settings</Link>
    <h1>Webhook inbox</h1>
    <p>Verified deliveries only. Encrypted payloads stay private. Processed, reviewed and ignored events expire after {{days}} days. Unresolved events stay until reviewed.</p>
    <div class="flex gap-4 flex-wrap items-end my-6">
      <label>Service<select v-model="provider" @change="filter">
        <option value="">All services</option><option v-for="p in providers" :key="p">{{p}}</option>
      </select></label>
      <label>Status<select v-model="status" @change="filter">
        <option value="">All statuses</option><option v-for="s in ['received','processed','ignored','review','reviewed','failed']" :key="s">{{s}}</option>
      </select></label>
      <button class="btn small secondary" @click="router.reload()">Refresh</button>
    </div>
    <RecordTable v-if="!selected.length && rows.length" title="Webhooks" :columns="['Event','Provider','Status','Received']" :rows="rows"/>
    <Link v-if="selected.length" :href="list">← Back to deliveries</Link>
    <article v-for="e in selected"  :key="e.id">
      <div><strong>{{e.provider}} · {{e.environment}} · {{e.event_type}}</strong>
        <small>{{new Date(e.created_at).toLocaleString()}} · Deliveries {{e.deliveries}} · {{e.event_id}}</small>
      </div>
      <div><strong class="capitalize">{{e.status}}</strong><small>{{e.result}}</small></div>
      <button v-if="e.manual_review" class="btn small" :disabled="retry.processing" @click="review(e)">Mark reviewed</button>
      <button v-else-if="!e.processed_at" class="btn small" :disabled="retry.processing" @click="retry.post('/admin/webhooks/'+e.id+'/retry',{preserveScroll:true})">Retry</button>
    </article>
    <p v-if="!records.data.length">No matching deliveries.</p>
    <div class="flex gap-4 mt-4"><Link v-if="records.prev_page_url" :href="records.prev_page_url">Previous</Link><Link v-if="records.next_page_url" :href="records.next_page_url">Next</Link></div>
  </main>
</template>
<style scoped>
article{display:grid;grid-template-columns:1.5fr 1fr auto;gap:1rem;padding:1rem 0;border-bottom:1px solid var(--line);overflow-wrap:anywhere}
small{display:block;margin-top:.3rem}
h1{font-size:2rem;margin:1rem 0}
@media(max-width:680px){article{grid-template-columns:1fr}}
</style>
