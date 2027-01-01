<script setup>
import {computed,ref} from 'vue'
import {History} from 'lucide-vue-next'
const props=defineProps(['estimate','invoice'])
const dialog=ref(null)
const formatter=new Intl.DateTimeFormat(undefined,{dateStyle:'medium',timeStyle:'short'})
const events=computed(()=>{
  const rows=[]
  function add(label,stamp,message){
    if(!stamp) return
    const date=new Date(stamp.includes('T')?stamp:stamp.replace(' ','T')+'Z')
    if(Number.isFinite(date.getTime())) rows.push({label,date,message})
  }
  const e=props.estimate
  if(e){
    for(const v of e.versions?.length ? e.versions : [e]){
      const suffix=' · v'+(v.version ?? 1)
      add((v.version>1?'Revised estimate sent':'Estimate sent')+suffix,v.sent_at ?? e.created_at,
        v.restored_from?'Based on v'+v.restored_from:null)
      for(const entry of v.declines ?? []){
        add('Estimate declined'+suffix,entry.at,entry.reason)
        add('Reopened for review'+suffix,entry.reopened_at)
      }
      if(v.status==='declined' && !v.declines?.length) add('Estimate declined'+suffix,v.decided_at)
      if(v.change_request) add('Changes requested'+suffix,v.decided_at,v.change_request)
      if(['accepted','converted'].includes(v.status)) add('Estimate accepted'+suffix,v.decided_at)
    }
  }else{
    const i=props.invoice
    if(i.recorded_at) add('No-charge invoice recorded',i.recorded_at)
    else add('Invoice issued',i.created_at)
    add('Payment received',i.paid_at)
  }
  return rows.sort((a,b)=>a.date-b.date)
})
</script>
<template>
  <button type="button" class="activity" aria-haspopup="dialog" @click="dialog.showModal()"><History :size="17"/>View activity</button>
  <dialog ref="dialog" aria-label="Activity history">
    <header><h2>Activity history</h2><button type="button" class="btn small secondary" @click="dialog.close()">Close</button></header>
    <p>{{estimate?.title ?? invoice.label}}</p>
    <ol>
      <li v-for="(event,index) in events" :key="index">
        <strong>{{event.label}}</strong>
        <time :datetime="event.date.toISOString()">{{formatter.format(event.date)}}</time>
        <p v-if="event.message">{{event.message}}</p>
      </li>
    </ol>
    <p v-if="!events.length">No activity recorded yet.</p>
  </dialog>
</template>
<style scoped>
.activity,header{display:flex;align-items:center;gap:8px;font-weight:700}
.activity{justify-self:start;width:fit-content;color:var(--sea);font-size:.9rem;cursor:pointer}
.activity:hover{text-decoration:underline}
header{justify-content:space-between;font-size:1.25rem}
dialog{margin:auto;width:min(92vw,520px);max-height:85dvh;overflow:auto;padding:24px;border:1px solid var(--line);border-radius:18px;background:var(--paper);color:var(--ink)}
dialog::backdrop{background:#061b3c88}
li{border-left:3px solid var(--sea);padding-left:16px;margin-top:20px}
time{display:block;font-size:.85rem;opacity:.8}
p{margin-top:8px;white-space:pre-wrap;overflow-wrap:anywhere}
</style>
