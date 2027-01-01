<script setup>
import EstimateResponse from './EstimateResponse.vue'
import {computed,ref} from 'vue'
import {Head,Link,useForm} from '@inertiajs/vue3'
import EstimateVersions from './EstimateVersions.vue'
import DocumentActivity from './DocumentActivity.vue'
import EstimateSummary from './EstimateSummary.vue'
import ServiceBreakdown from './ServiceBreakdown.vue'
const props=defineProps(['offer','customer','isAdmin','notice','projects','canRevise'])
const path='/work/estimates/'+props.offer.id
const reference=(prefix,id)=>prefix+'-'+String(id).padStart(5,'0')
const decision=useForm({estimate_version:props.offer.current_version,decision:'',reason:''})
const declining=ref(false)
function decide(value){
  decision.decision=value
  if(value!=='declined') decision.reason=''
  decision.post(path+'/decision',{preserveState:'errors'})
}
const dialog=ref(null), existing=ref(false), name=ref(''), code=ref('')
const form=useForm({title:props.offer.title,description:props.offer.scope,project_id:props.offer.project_id})
const results=computed(()=>props.projects.filter(p=>
  p.title.toLowerCase().includes(name.value.trim().toLowerCase()) &&
  reference('PRJ',p.id).includes(code.value.trim().toUpperCase())))
function open(pick){
  existing.value=pick
  form.clearErrors()
  if(!dialog.value.open) dialog.value.showModal()
}
function convert(){
  form.transform(({title,description,project_id})=>existing.value?{project_id}:{title,description})
    .post(path+'/convert',{preserveState:'errors'})
}
</script>
<template>
  <Head :title="offer.title"/>
  <main class="wrap py-10">
    <Link :href="isAdmin?'/admin/estimates':'/work?view=estimates'">← All estimates</Link>
    <p v-if="notice" role="status">{{notice}}</p>
    <section>
      <div class="actions"><strong>{{reference('EST',offer.id)}} · v{{offer.current_version}} · {{customer.name}}</strong>
        <span class="badge">{{offer.status==='accepted' && isAdmin?'Accepted — Awaiting Conversion':offer.status==='needs_revision'?'Changes requested':offer.status}}</span>
      </div>
      <h1>{{offer.title}}</h1>
      <strong>{{(offer.amount_cents/100).toLocaleString('en-US',{style:'currency',currency:'USD'})}} before tax · Target {{offer.due_date}}</strong>
      <h2>Scope of work</h2><p>{{offer.scope}}</p>
      <ServiceBreakdown :lines="offer.lines"/>
      <EstimateSummary :offer="offer"/>
      <div class="flex flex-wrap gap-4"><DocumentActivity :estimate="offer"/><EstimateVersions :offer="offer" :restore="isAdmin && canRevise"/></div>
      <p v-if="offer.change_request" class="whitespace-pre-wrap break-words"><strong>Requested changes</strong><br>{{offer.change_request}}</p>
      <div v-for="error in decision.errors" role="alert">{{error}}</div>
      <template v-if="!isAdmin && offer.status==='pending'">
        <form v-if="declining" @submit.prevent="decide('declined')">
          <label>Reason for declining (optional)<textarea v-model="decision.reason" maxlength="1000"/></label>
          <div class="actions">
            <button class="btn small" :disabled="decision.processing">Confirm decline</button>
            <button type="button" class="btn small secondary" @click="declining=false">Cancel</button>
          </div>
        </form>
        <EstimateResponse v-else :id="offer.id" :version="offer.current_version" :busy="decision.processing">
            <template #accept><button class="btn" :disabled="decision.processing" @click="decide('accepted')">Accept estimate</button></template>
            <template #decline><button class="btn secondary" :disabled="decision.processing" @click="declining=true">Decline estimate</button></template>
          </EstimateResponse>
      </template>
      <template v-if="canRevise">
        <Link v-if="isAdmin" class="btn small justify-self-end" :href="'/work/estimates/create?customer='+customer.id+'&revision='+offer.id+(offer.inquiry_id?'&inquiry='+offer.inquiry_id:'')">Revise estimate</Link>
        <button v-else-if="offer.status==='declined'" class="btn"  :disabled="decision.processing" @click="decide('reconsider')">Reconsider estimate</button>
      </template>
    </section>
    <section v-if="isAdmin && offer.status==='accepted'">
      <h2>Convert to project</h2>
      <p>Accepted {{offer.decided_at}}. Each approved item will become a project task. The original estimate stays locked.</p>
      <div v-if="customer.is_active" class="actions">
        <button v-if="!offer.project_id" class="btn" @click="open(false)">Create New Project</button>
        <button class="btn secondary" @click="open(true)">Add to Existing Project</button>
      </div>
      <p v-else>Reactivate this customer before converting.</p>
      <dialog ref="dialog" aria-labelledby="conversion" @cancel="form.processing && $event.preventDefault()">
        <form @submit.prevent="convert">
          <h2 id="conversion">{{existing?'Add to Existing Project':'Create New Project'}}</h2>
          <p>{{customer.name}} · {{reference('CUS',customer.id)}} · {{reference('EST',offer.id)}}</p>
          <template v-if="existing">
            <div class="actions">
              <label>Project name<input type="search" v-model="name" @input="form.project_id=null"></label>
              <label>Project ID<input type="search" v-model="code" @input="form.project_id=null"></label>
            </div>
            <table v-if="results.length">
              <thead><tr><th>ID</th><th>Name</th><th>Status</th></tr></thead>
              <tbody><tr v-for="p in results" :key="p.id" @click="form.project_id=p.id" :class="{selected:form.project_id===p.id}">
                <td><label><input type="radio" name="project" v-model="form.project_id" :value="p.id">{{reference('PRJ',p.id)}}</label></td>
                <td>{{p.title}}</td><td>{{p.status.replaceAll('_',' ')}}</td>
              </tr></tbody>
            </table>
            <p v-else>No matching open projects. <button v-if="!offer.project_id" type="button" @click="open(false)">Create New Project</button></p>
          </template>
          <template v-else>
            <label>Project name<input required maxlength="160" v-model.trim="form.title"></label>
            <label>Description<textarea rows="6" maxlength="4000" v-model="form.description"/></label>
          </template>
          <div v-for="message in form.errors" role="alert">{{message}}</div>
          <div class="actions">
            <button type="button" class="btn secondary" :disabled="form.processing" @click="dialog.close()">Cancel</button>
            <button class="btn" :disabled="form.processing || (existing && !form.project_id)">{{form.processing?'Converting…':existing?'Add to project':'Create project'}}</button>
          </div>
        </form>
      </dialog>
    </section>
  </main>
</template>
<style scoped>
main{max-width:920px}
section,dialog{background:var(--paper,white);color:var(--ink);padding:clamp(16px,3vw,32px);border-radius:18px;border:1px solid var(--line)}
section{margin-top:20px}
section,form,label{display:grid;gap:14px;min-width:0;overflow-wrap:anywhere}
h1{font-size:clamp(1.6rem,4vw,2.5rem);line-height:1.15}
h1,h2,label{font-weight:700}
h2{font-size:1.2rem}
p{white-space:pre-wrap}
.actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:space-between}
.badge,[role=status],.selected{background:var(--wash);color:var(--sea);padding:8px 12px;border-radius:10px;text-transform:capitalize}
dialog{margin:auto;width:min(94vw,680px);max-height:90dvh;overflow:auto}
dialog::backdrop{background:#061b3c88}
.actions label{flex:1 1 180px}
input,textarea{width:100%;padding:10px;border:1px solid var(--line);border-radius:8px;font-weight:400}
th,td{text-align:left;padding:10px 4px;border-bottom:1px solid var(--line)}
td label{display:flex;align-items:center;gap:6px}
input[type=radio]{width:auto}
tbody tr,td label{cursor:pointer}
[role=alert]{color:#bd3943}
</style>
