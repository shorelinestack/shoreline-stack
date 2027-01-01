<script setup>
import {ref, nextTick} from 'vue'
import {Head, Link, router, useForm} from '@inertiajs/vue3'
import RecordTable from './RecordTable.vue'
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
  ...(props.savedDraft && {...props.savedDraft,scope:props.savedDraft.scope??'',terms:props.savedDraft.terms??'',
    amount:props.savedDraft.amount??'',due_date:props.savedDraft.due_date??''})
})
const defaults = props.discountCatalog.filter(d=>props.defaultDiscounts.includes(d.id)).map(d=>preset(d))
if (!source && !props.savedDraft) {
  if (defaults.length) estimate.lines.push({service_id:0,quantity:1,rate:'',description:'',discounts:defaults.map(d=>({...d}))})
}
const scopeEditor = ref(null)
function sendEstimate() {
  if (!estimate.scope.trim()) return scopeEditor.value.open()
  estimate.post('/work/estimates',{preserveState:'errors'})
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
      <strong>Preparing v{{source.current_version+1}} · Sending a revision keeps the original in estimate history.</strong>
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
      <form v-else data-testid="estimate-form" @submit.prevent="sendEstimate">
          <section class="block">
            <h2>Estimate</h2>
            <label>Estimate title<input name="title" v-model="estimate.title" maxlength="160" required></label>
            <ScopeEditor ref="scopeEditor" v-model="estimate.scope" :title="estimate.title" @saved="estimate.clearErrors('scope')" />
            <label>Estimated start<input name="estimated_start" type="date" v-model="estimate.estimated_start"></label>
          </section>
          <details class="block" :open="!!estimate.milestones.length">
            <summary>Milestones <small>{{estimate.milestones.length || 'Optional'}}</small></summary>
            <MilestoneFields v-model="estimate.milestones"/>
          </details>
          <ServiceLines :catalog="[...catalog,{id:0,unit:'fixed',code:'FIXED',name:'Fixed price'}]" :form="estimate" />
          <section class="block">
            <h2>Payment</h2>
            <label>Estimated total before tax (USD)<input name="amount" v-model="estimate.amount" :readonly="estimate.lines.length > 0" inputmode="decimal" placeholder="0.00" required></label>
            <label>Payment terms<textarea name="terms" v-model="estimate.terms" maxlength="4000" rows="2" required></textarea></label>
          </section>
          <details class="block" :open="!!(estimate.requirements || estimate.blockers)">
            <summary>Customer blockers / requirements <small v-if="!estimate.requirements && !estimate.blockers">Optional</small></summary>
            <div class="pair">
              <label>Customer requirements<textarea v-model="estimate.requirements" placeholder="Content, photos, access…" rows="2" maxlength="4000"/></label>
              <label>Potential blockers<textarea v-model="estimate.blockers" placeholder="Third-party approvals…" rows="2" maxlength="4000"/></label>
            </div>
          </details>
          <section class="block">
            <h2>Completion</h2>
            <label>Estimated completion<input name="due_date" v-model="estimate.due_date" :min="estimate.estimated_start || undefined" type="date" required></label>
          </section>
          <div v-for="message in estimate.errors" role="alert">{{ message }}</div>
          <div class="estimate-actions">
            <button type="button" class="btn small secondary" :disabled="estimate.processing" @click="estimate.post('/work/estimates/drafts',{preserveState:'errors'})">Save draft</button>
            <button class="btn small" :disabled="estimate.processing">{{ source ? 'Send revised estimate' : 'Send estimate' }}</button>
          </div>
      </form>
    </template>
    <p v-else-if="customer">This account is inactive.</p>
  </main>
</template>
<style scoped>
details.block{display:block}
.block summary{cursor:pointer;font-size:1.15rem;font-weight:700;color:var(--ink)}
.block summary small{font-size:.8rem;font-weight:500;margin-left:8px}
.block[open] summary{margin-bottom:12px}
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
@container(min-width:800px){
  .sheet form[data-testid=estimate-form] :deep(.block){position:relative;padding-left:210px;background:linear-gradient(to right,var(--wash) 188px,var(--line) 188px,var(--line) 189px,transparent 189px)}
  .sheet form[data-testid=estimate-form] :deep(.block h2),.sheet .block>h2{position:absolute;left:18px;top:20px;width:158px;font-size:1rem}
  .sheet form[data-testid=estimate-form] :deep(.block summary){font-size:1rem;margin-left:-192px;min-height:26px}
  .sheet form[data-testid=estimate-form] :deep(.block[open] summary){float:left;width:165px}
  .sheet :deep(.block>.spread){justify-content:flex-end}
}
</style>
