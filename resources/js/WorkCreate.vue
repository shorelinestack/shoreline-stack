<script setup>
import {computed,ref, nextTick} from 'vue'
import {Head, Link, router, useForm, usePage} from '@inertiajs/vue3'
import RecordTable from './RecordTable.vue'
import ProjectTemplatePicker from './ProjectTemplatePicker.vue'
import MilestoneFields from './MilestoneFields.vue'
import ScopeEditor from './ScopeEditor.vue'
import {preset,copyDiscounts} from './discounts'
import ServiceLines from './ServiceLines.vue'

const props = defineProps(['discountCatalog','defaultDiscounts','savedDraft','revision','mode','customer','customers','projects','catalog','inquiry','notice'])
const source = props.revision
const title = source ? 'Revise estimate #'+source.id : {estimate:'Create estimate',project:'Create project',link:'Add to existing project'}[props.mode]
const path = props.mode==='estimate' ? '/work/estimates/create' : '/work/projects/create'
const back = props.inquiry ? '/admin/inquiries/'+props.inquiry.id : props.mode==='estimate' ? '/admin/estimates' : '/admin/projects'
const initialProject = props.projects.find(p=>p.id===Number(new URLSearchParams(location.search).get('project')))?.id ?? null
const addEstimate = ref(false)
function submitProject(form, url) {
  form.transform(data=>({...data,add_estimate:addEstimate.value && (form!==personForm || !!data.title)}))
    .post(url,{preserveState:'errors'})
}
const projectForm = useForm({user_id:props.customer?.id, inquiry:props.inquiry?.id, title:'', request_id:crypto.randomUUID()})
const linkForm = useForm({user_id:props.customer?.id, inquiry:props.inquiry?.id, project_id:null})
const projectId = props.savedDraft?.project_id ?? source?.project_id ?? props.inquiry?.project_id ?? initialProject
const linkedProject = props.projects.find(p=>p.id===projectId)
function estimateTitle() {
  if (!props.customer) return ''
  const name = props.customer.name.trim()
  if (!linkedProject) return ('Estimate for '+name+(props.inquiry?' - INQ-'+String(props.inquiry.id).padStart(5,'0'):'')).slice(0,160)
  const project = linkedProject.title.trim()
  const subject = project.toLowerCase().startsWith(name.toLowerCase()) ? project : name+' – '+project
  return Array.from('Estimate for '+subject).slice(0,160).join('')
}
const defaultTitle = estimateTitle()
const estimate = useForm({
  revision_of: source?.id, base_version: source?.current_version, restored_from: source?.restored_from,
  project_id: projectId,
  user_id: props.customer?.id, inquiry_id: props.inquiry?.id ?? null, title: source?.title ?? defaultTitle, scope: source?.scope ?? props.inquiry?.message ?? '',
  milestones:(source?.milestones ?? []).map(m=>({...m})),
  estimated_start:source?.estimated_start ?? '', requirements:source?.requirements ?? '', blockers:source?.blockers ?? '',
  terms: source?.terms ?? '', due_date: source?.due_date ?? '', amount: source ? (source.amount_cents/100).toFixed(2) : '',
  lines: (source?.lines ?? []).map(line => ({
    ...copyDiscounts(line),service_id: Number(line.service_id), quantity: Number(line.quantity),
    rate: (line.rate_cents/100).toFixed(2), description: line.description ?? ''
  })), request_id: crypto.randomUUID(), version:0,
  ...source?.replace_draft,
  ...(props.savedDraft && {...props.savedDraft,scope:props.savedDraft.scope??'',terms:props.savedDraft.terms??'',
    amount:props.savedDraft.amount??'',due_date:props.savedDraft.due_date??''})
})
const defaults = props.discountCatalog.filter(d=>props.defaultDiscounts.includes(d.id)).map(d=>preset(d))
if (!source && !props.savedDraft) {
  if (defaults.length) estimate.lines.push({service_id:0,quantity:1,rate:'',description:'',discounts:defaults.map(d=>({...d}))})
}
const scopeEditor = ref(null)
const tabs=['Estimate','Milestones','Services','Discounts','Payment','Requirements','Completion']
const initialTab=new URLSearchParams(location.search).get('tab')
const active=ref(props.savedDraft ? Math.max(0,tabs.findIndex(t=>t.toLowerCase()===initialTab)) : 0)
const compare=Boolean(usePage().props.previewTabs) || location.origin==='http://127.0.0.1:8191'
const layoutKey='shoreline.estimateLayout'
const v2=ref(false)
const sections=computed(()=>v2.value?[3,2,1,5]:[0,1,2,3,4,5,6])
function switchLayout(next) {
  v2.value=next
  if(!sections.value.includes(active.value)) active.value=sections.value[0]
  try { sessionStorage.setItem(layoutKey,next?'2':'1') } catch {}
}
if(compare) {
  try { if(sessionStorage.getItem(layoutKey)==='2') switchLayout(true) } catch {}
}
function arrowTab(delta) {
  const list=sections.value
  selectTab(list[(list.indexOf(active.value)+delta+list.length)%list.length])
}
const endDate=computed(()=>{
  if(!estimate.estimated_start || !estimate.milestones.length) return ''
  const days=estimate.milestones.map(m=>m.days_from_start)
  if(days.some(n=>n==null || n==='' || !Number.isInteger(Number(n)) || n<0 || n>3650)) return ''
  const start=new Date(estimate.estimated_start+'T00:00:00Z')
  if(!Number.isFinite(start.getTime())) return ''
  start.setUTCDate(start.getUTCDate()+Math.max(...days))
  return start.toISOString().slice(0,10)
})
estimate.transform(data=>v2.value && endDate.value ? {...data,due_date:endDate.value} : data)
const editorForm=ref(null)
const serviceEditor=ref(null)
const estimateCatalog=computed(()=>[...props.catalog,{id:0,unit:'fixed',code:'FIXED',name:'Fixed price'}])
const money=cents=>(cents/100).toLocaleString('en-US',{style:'currency',currency:'USD'})
function selectTab(index) {
  if(!sections.value.includes(index)) return
  active.value=index
  nextTick(()=>document.getElementById('edit-tab-'+index)?.focus())
}
function onError(errors) {
  const field=Object.keys(errors)[0] ?? ''
  const [,line,,discount]=field.split('.')
  selectTab(field.includes('discounts')?(estimate.lines[line]?.discounts?.[discount]?.scope==='item'?2:3):field.startsWith('lines')?2:field.startsWith('milestones')?1:
    ({amount:4,terms:4,requirements:5,blockers:5,due_date:6}[field]??0))
}
async function sendEstimate() {
  if (!estimate.scope.trim()) {
    if(!v2.value) active.value=0
    await nextTick()
    return scopeEditor.value.open()
  }
  const invalid=editorForm.value.querySelector('input:invalid,textarea:invalid,select:invalid')
  if(invalid) {
    const step=Number(invalid.closest('[data-step]')?.dataset.step ?? 0)
    if(sections.value.includes(step)) active.value=step
    await nextTick()
    invalid.reportValidity()
    return
  }
  if(v2.value && !Number(estimate.amount)) {
    selectTab(2)
    estimate.setError('amount','Add a priced service or fixed price before sending.')
    return
  }
  estimate.post('/work/estimates',{preserveState:'errors',onError})
}
const addingCustomer = ref(false)
const nameInput = ref(null)
const personForm = useForm({name:'', email:'', phone:'', title:'', start_date:'', production_url:'', preview_url:'', return_to:'work'})
function toggleCustomer() {
  addingCustomer.value = !addingCustomer.value
  personForm.reset()
  personForm.clearErrors()
  if (addingCustomer.value) nextTick(() => nameInput.value?.focus())
}

</script>
<template>
  <Head :title="title+' | Shoreline Stack'" />
  <main class="wrap py-10" :class="{sheet:mode==='estimate'}">
    <Link :href="back">← {{ inquiry ? 'Back to inquiry' : mode==='estimate' ? 'All estimates' : 'All projects' }}</Link>
    <h1>{{ title }}</h1>
    <section v-if="source" class="context">
      <strong>{{savedDraft?'Saved draft':'Preparing'}} · v{{source.current_version+1}}</strong>
      <p>Customers see v{{source.current_version}} until you send this revision. Saving updates the same private draft.</p>
      <p v-if="source.replace_draft" role="alert">Saving or sending this restored version will replace the pending draft.</p>
      <p v-if="estimate.restored_from">Restored from v{{estimate.restored_from}}. Review the details before sending.</p>
      <p v-if="source.change_request" class="whitespace-pre-wrap break-words">Requested changes · {{ source.change_request }}</p>
      <p v-if="source.declines?.at(-1)?.reason" class="whitespace-pre-wrap">Customer feedback · {{ source.declines.at(-1).reason }}</p>
    </section>
    <p v-if="notice" role="status">{{ notice }}</p>
    <template v-if="mode==='estimate'">
      <section v-if="!customer" aria-labelledby="pick-customer">
        <h2 id="pick-customer">Choose a customer</h2>
        <RecordTable title="Customers" :columns="['Customer','Email']" :rows="customers.map(c=>({href:path+'?customer='+c.id,cells:[c.name,c.email]}))"/>
      </section>
      <template v-else>
        <section class="context summary" aria-labelledby="customer-title">
          <h2 id="customer-title">Customer</h2>
          <strong>{{customer.name}}</strong>
          <div class="flex flex-wrap gap-x-5 gap-y-1">
            <a :href="'mailto:'+customer.email">{{customer.email}}</a>
            <a v-if="customer.phone" :href="'tel:'+customer.phone">{{customer.phone}}</a>
          </div>
          <div v-if="defaults.length" class="loyalty">
            <b>Default discounts</b>
            <span v-for="d in defaults" :key="d.discount_id">{{d.description}} · {{d.type==='fixed'?'$'+d.value:d.value+'%'}}
              {{estimate.lines.some(l=>l.discounts?.some(a=>a.discount_id===d.discount_id))?'':'(not applied)'}}
            </span>
          </div>
        </section>
        <section v-if="linkedProject" class="context summary" aria-labelledby="project-title">
          <h2 id="project-title">Project</h2>
          <strong>{{linkedProject.title}}</strong>
          <div class="flex flex-wrap gap-x-4 gap-y-1">
            <span>Project #{{linkedProject.id}}</span>
            <span class="capitalize">{{linkedProject.status.replaceAll('_',' ')}}</span>
            <span v-if="linkedProject.start_date">Start date {{linkedProject.start_date}}</span>
            <span v-if="inquiry">INQ-{{String(inquiry.id).padStart(5,'0')}}</span>
          </div>
          <details v-if="inquiry"><summary>Original request</summary><p class="whitespace-pre-wrap">{{inquiry.message}}</p></details>
        </section>
        <section v-else-if="customer.is_active">
          <p>After acceptance, you can create a project or add this estimate to an open project.</p>
        </section>
      </template>
    </template>
    <section v-else-if="inquiry" class="context">
      <strong>{{customer.name}} · INQ-{{String(inquiry.id).padStart(5,'0')}}</strong>
      <p class="whitespace-pre-wrap">{{inquiry.message}}</p>
    </section>
    <div v-else class="flex items-end gap-3 flex-wrap mb-6">
      <label class="grow">Customer
        <select name="customer" :value="customer?.id ?? ''" :disabled="addingCustomer || !!source" @change="router.get(path,{customer:$event.target.value})">
          <option disabled value="">Choose a customer</option>
          <option v-for="user in customers" :key="user.id" :value="user.id">{{user.name}} · {{user.email}}</option>
        </select>
      </label>
      <button v-if="mode==='project'" class="btn small secondary" @click="toggleCustomer">{{addingCustomer?'Cancel':'New Customer'}}</button>
    </div>
    <form v-if="addingCustomer" id="new-customer" class="placeholder grid gap-4" @submit.prevent="submitProject(personForm,'/admin/customers')">
      <h2>New customer</h2>
      <div class="grid sm:grid-cols-3 gap-4">
        <label>Name<input ref="nameInput" v-model.trim="personForm.name" required maxlength="100"></label>
        <label>Email<input v-model.trim="personForm.email" type="email" required maxlength="254"></label>
        <label>Phone (optional)<input v-model.trim="personForm.phone" type="tel" maxlength="40"></label>
      </div>
      <fieldset class="grid gap-3">
        <legend class="font-semibold mb-2">First project (optional)</legend>
        <div class="grid sm:grid-cols-2 gap-4">
          <label>Project name<input v-model.trim="personForm.title" maxlength="160" placeholder="e.g. Website redesign" :required="!!(personForm.start_date || personForm.production_url || personForm.preview_url)"></label>
          <label>Start date<input type="date" v-model="personForm.start_date"></label>
          <label>Production URL<input type="url" v-model.trim="personForm.production_url" placeholder="https://" maxlength="2048"></label>
          <label>Preview URL<input type="url" v-model.trim="personForm.preview_url" placeholder="https://" maxlength="2048"></label>
        </div>
        <small>Customers can see these details. Leave any unknown dates or links blank.</small>
      </fieldset>
      <label v-if="personForm.title" class="flex items-center gap-2"><input type="checkbox" style="width:auto" v-model="addEstimate">Add estimate after creating the project</label>
      <small>The new customer will receive an email to set their password.</small>
      <small v-if="customer">Creating a customer switches workspaces and clears unsaved forms for {{customer.name}}.</small>
      <div v-for="(message, field) in personForm.errors" :key="field" role="alert">{{message}}</div>
      <button class="btn small justify-self-start" :disabled="personForm.processing">{{personForm.title ? 'Create customer and project' : 'Create customer'}}</button>
    </form>

    <template v-else-if="customer?.is_active">
      <form v-if="mode==='project'" data-testid="new-project" @submit.prevent="submitProject(projectForm,'/work/projects')">
        <label>New project name<input name="title" v-model.trim="projectForm.title" required maxlength="160" placeholder="e.g. Landscaping website"></label>
        <label class="flex items-center gap-2"><input type="checkbox" style="width:auto" v-model="addEstimate">Add estimate after creating the project</label>
        <small>Estimates are optional. You can add one later from the project.</small>
        <div v-for="error in projectForm.errors" role="alert">{{error}}</div>
        <button class="btn" :disabled="projectForm.processing">Create project</button>
      </form>
      <form v-else-if="mode==='link'" @submit.prevent="submitProject(linkForm,'/work/projects/link')">
        <label>Existing project
          <select required v-model="linkForm.project_id">
            <option disabled :value="null">Select a project</option>
            <option v-for="item in projects" :key="item.id" :value="item.id">{{item.title}} · #{{item.id}}</option>
          </select>
        </label>
        <Link v-if="!projects.length" :href="'/work/projects/create?customer='+customer.id+'&inquiry='+inquiry.id">No available projects. Create one →</Link>
        <div v-for="error in linkForm.errors" role="alert">{{error}}</div>
        <label v-if="projects.length" class="flex items-center gap-2"><input type="checkbox" style="width:auto" v-model="addEstimate">Add a new estimate for this request</label>
        <button class="btn" :disabled="!linkForm.project_id || linkForm.processing">Link project</button>
      </form>
      <form v-else data-testid="estimate-form" ref="editorForm" :class="{overview:v2}" novalidate @submit.prevent="sendEstimate">
          <div v-if="compare" class="layouts" role="group" aria-label="Editor layout">
            <span>Editor layout</span>
            <button type="button" :aria-pressed="!v2" @click="switchLayout(false)">V1 · All tabs</button>
            <button type="button" :aria-pressed="v2" @click="switchLayout(true)">V2 · Estimate form</button>
          </div>
          <section class="block" :role="v2?'region':'tabpanel'" id="edit-panel-0" :aria-labelledby="v2?'main-heading':'edit-tab-0'" data-step="0" v-show="v2 || active===0">
            <h2 id="main-heading">Estimate</h2>
            <ProjectTemplatePicker :form="estimate"/>
            <label>Estimate title<input name="title" v-model="estimate.title" maxlength="160" required></label>
            <ScopeEditor ref="scopeEditor" v-model="estimate.scope" :title="estimate.title" @saved="estimate.clearErrors('scope')" />
            <div class="pair">
              <label>Estimated start<input name="estimated_start" type="date" v-model="estimate.estimated_start"></label>
              <label v-if="v2">Estimated end
                <input v-if="endDate" type="date" :value="endDate" readonly>
                <input v-else type="date" v-model="estimate.due_date" :min="estimate.estimated_start || undefined" required>
                <small>{{endDate?'Calculated from the last milestone.':'Set a start and milestone to calculate, or enter a date.'}}</small>
              </label>
            </div>
            <template v-if="v2">
              <label>Payment terms<textarea name="terms" v-model="estimate.terms" maxlength="4000" rows="2" required></textarea></label>
              <div class="calculated" aria-live="polite"><strong>Estimated total before tax</strong>
                <output>{{money(Math.round(Number(estimate.amount || 0)*100))}}</output>
              </div>
              <small v-if="!estimate.lines.length">{{estimate.amount?'Existing fixed price. Add services to replace it.':'Add a service or fixed price in Services to calculate the total.'}}</small>
            </template>
          </section>
          <div role="tablist" aria-label="Estimate sections">
            <button v-for="i in sections" :key="i" type="button" role="tab"
              :id="'edit-tab-'+i" :aria-selected="active===i" :aria-controls="'edit-panel-'+i" :tabindex="active===i?0:-1"
              @keydown.right.prevent="arrowTab(1)" @keydown.left.prevent="arrowTab(-1)"
              @click="active=i">{{tabs[i]}}<span v-if="i===3 && estimate.lines.some(l=>l.discounts?.length)" aria-hidden="true"> •</span></button>
          </div>
          <section class="block" role="tabpanel" id="edit-panel-1" aria-labelledby="edit-tab-1" data-step="1" v-show="active===1">
            <h2>Milestones</h2>
            <MilestoneFields v-model="estimate.milestones"/>
          </section>
          <ServiceLines ref="serviceEditor" :step="active" :catalog="estimateCatalog" :form="estimate" />
          <section v-if="!v2" class="block" role="tabpanel" id="edit-panel-4" aria-labelledby="edit-tab-4" data-step="4" v-show="active===4">
            <h2>Payment</h2>
            <dl v-if="serviceEditor?.prices.rows.length" class="payment-summary">
              <div><dt>Services subtotal</dt><dd>{{serviceEditor.gross==null?'—':money(serviceEditor.gross)}}</dd></div>
              <div v-for="row in serviceEditor.prices.rows">
                <dt>{{row.d.scope==='item'?'Item '+(row.index+1)+' · ':''}}{{row.d.description || 'Discount'}} {{row.d.type==='percent'?'('+row.d.value+'%)':''}}</dt>
                <dd>{{row.invalid?'Check discount':'−'+money(row.amount)}}</dd>
              </div>
            </dl>
            <label>Estimated total before tax (USD)<input name="amount" v-model="estimate.amount" :readonly="estimate.lines.length > 0" inputmode="decimal" placeholder="0.00" required></label>
            <label>Payment terms<textarea name="terms" v-model="estimate.terms" maxlength="4000" rows="2" required></textarea></label>
          </section>
          <section class="block" role="tabpanel" id="edit-panel-5" aria-labelledby="edit-tab-5" data-step="5" v-show="active===5">
            <h2>Customer blockers / requirements</h2>
            <ScopeEditor optional field="requirements" label="Customer requirements" :title="estimate.title"
              v-model="estimate.requirements" placeholder="Content, photos, access…" @saved="estimate.clearErrors('requirements')"/>
            <ScopeEditor optional field="blockers" label="Potential blockers" :title="estimate.title"
              v-model="estimate.blockers" placeholder="Third-party approvals…" @saved="estimate.clearErrors('blockers')"/>
          </section>
          <section v-if="!v2" class="block" role="tabpanel" id="edit-panel-6" aria-labelledby="edit-tab-6" data-step="6" v-show="active===6">
            <h2>Completion</h2>
            <label>Estimated completion<input name="due_date" v-model="estimate.due_date" :min="estimate.estimated_start || undefined" type="date" required></label>
          </section>
          <div v-for="message in estimate.errors" role="alert">{{ message }}</div>
          <div class="estimate-actions">
            <button type="button" class="btn small secondary" :disabled="estimate.processing" @click="estimate.post('/work/estimates/drafts?tab='+tabs[active].toLowerCase(),{preserveState:'errors',preserveScroll:true,onError})">Save draft</button>
            <button class="btn small" :disabled="estimate.processing">{{ source ? 'Send revised estimate' : 'Send estimate' }}</button>
          </div>
      </form>
    </template>
    <p v-else-if="customer">This account is inactive.</p>
  </main>
</template>
<style scoped>
form[data-testid=estimate-form]{padding:0;background:none;border:0}
.block,.loyalty{display:grid;gap:14px;min-width:0;padding:clamp(16px,3vw,26px);background:var(--paper);border:1px solid var(--line);border-radius:16px}
.loyalty{background:var(--wash);gap:4px;padding:12px;font-size:14px}

.estimate-actions{display:flex;justify-content:flex-end;flex-wrap:wrap;gap:10px}
@media(max-width:430px){.estimate-actions .btn{padding:8px;font-size:13px}}
h2{font-size:1.25rem;font-weight:700;color:var(--ink)}
.summary{display:grid;gap:6px}
.summary h2{font-size:.82rem;letter-spacing:.08em;text-transform:uppercase;color:var(--sea)}
.summary strong{font-size:1.2rem}
.summary summary{cursor:pointer;color:var(--sea);margin-top:6px}
main.wrap{max-width:800px;overflow-wrap:anywhere}
h1{font-size:clamp(2rem,5vw,3rem);margin:14px 0 24px}
.context,form{padding:clamp(16px,3vw,28px);background:var(--paper);border:1px solid var(--line);border-radius:16px;margin-bottom:18px}
form{display:grid;gap:18px;grid-template-columns:minmax(0,1fr)}
label,select{min-width:0;max-width:100%}
.pair{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:16px}
[role=status]{color:var(--sea);margin-bottom:16px}
.sheet{container-type:inline-size}
main.sheet{max-width:1060px}
.sheet form[data-testid=estimate-form]{gap:0;background:var(--paper);border:1px solid var(--line);border-radius:15px}
.sheet form[data-testid=estimate-form] :deep(.block){border:0;border-radius:0;border-bottom:1px solid var(--line);padding:18px;background:transparent}
.sheet :deep(.service-lines.sections){gap:0}
.sheet .estimate-actions,.sheet [role=alert]{padding:16px}
[role=tablist]{display:flex;flex-wrap:wrap;gap:4px;padding:10px;border-bottom:1px solid var(--line);background:var(--wash);border-radius:15px 15px 0 0}
[role=tab]{padding:10px 13px;border-radius:8px;font-size:14px;font-weight:700;color:var(--ink)}
[role=tab][aria-selected=true]{background:#2156d6;color:white}
[role=tab]:focus-visible{outline:2px solid var(--sea);outline-offset:2px}
.payment-summary{display:grid;gap:6px;font-variant-numeric:tabular-nums}
.payment-summary div{display:flex;justify-content:space-between;gap:12px}
.payment-summary dd{white-space:nowrap;font-weight:700}
.layouts{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:6px;padding:10px 16px;font-size:13px}
.layouts button{padding:6px 10px;border:1px solid var(--line);border-radius:8px;font-weight:700}
.layouts button[aria-pressed=true]{background:var(--ink);color:var(--paper)}
form:not(.overview) [role=tablist]{order:-1}
form:not(.overview) .layouts{order:-2}
.overview [role=tablist]{border-radius:0}
.calculated{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;background:var(--wash);padding:14px 16px;border-radius:10px}
.calculated output{font-size:1.4rem;font-weight:800;font-variant-numeric:tabular-nums}
.pair small{display:block;font-weight:400;margin-top:5px}
</style>
