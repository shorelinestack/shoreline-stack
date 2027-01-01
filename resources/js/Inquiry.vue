<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, CalendarClock, FilePlus2, History, LockKeyhole, Mail, Send, Trash2, UserPlus } from 'lucide-vue-next'

const props = defineProps(['employees','estimateId','inquiry', 'hasEstimate', 'linkedProject', 'accounts', 'statuses', 'history', 'simulatedMail', 'mailpit', 'notice'])
const endpoint = computed(() => '/admin/inquiries/' + props.inquiry.id)
const number = computed(() => 'INQ-' + String(props.inquiry.id).padStart(5, '0'))
const label = value => value.charAt(0).toUpperCase() + value.slice(1).replaceAll('_', ' ')
const date = value => new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z')
  .toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/New_York' }) + ' ET'
const delivery = {
  submitted: 'Submitted to mail provider', simulated: 'Simulated · no email sent',
  failed: 'Failed to send', pending: 'Pending',
}
const assigned = computed(() => props.accounts.find(person => person.id === props.inquiry.user_id))
const match = computed(() => props.accounts.find(person => person.email.toLowerCase() === props.inquiry.email.toLowerCase()))
const settings = useForm({ status: '', user_id: null, employee_id:null })
const customer = useForm({})
const reply = useForm({ subject: '', body: '', request_id: '' })
const note = useForm({ body: '', request_id: '' })
const removal = useForm({})
const starter = useForm({})
const guest = computed(()=>!props.inquiry.user_id && !match.value)
const canBegin = computed(()=>(guest.value || assigned.value?.is_active) && !props.hasEstimate &&
  !['closed','archived','spam','converted'].includes(props.inquiry.status) &&
  (!props.inquiry.project_id || (props.linkedProject && !['completed','cancelled'].includes(props.linkedProject.status))))
function beginEstimate() {
  starter.transform(()=>guest.value ? {create_customer:true} : {user_id:assigned.value.id}).post('/work/inquiries/'+props.inquiry.id+'/estimate')
}
function deleteNote(id) {
  if (busy.value || !window.confirm('Permanently delete this internal note? This cannot be undone.')) return
  removal.delete(endpoint.value + '/notes/' + id, {preserveScroll:true, preserveState:true})
}
const busy = computed(() => [settings, customer, reply, note, removal, starter].some(form => form.processing))
const linking = ref(false)
const nextStep = computed(()=>({
  new:['Mark contacted','contacted'],
  awaiting_customer:['Resume review','contacted']
})[props.inquiry.status])
function advance() {
  settings.status=nextStep.value[1]
  save()
}
const writingNote = ref(false)
function syncSettings() {
  settings.defaults({ employee_id:props.inquiry.employee_id, status: props.inquiry.status, user_id: props.inquiry.user_id })
  linking.value=false
  settings.reset()
  settings.clearErrors()
  customer.clearErrors()
}
function freshDraft(form) {
  form.reset()
  form.clearErrors()
  form.request_id = crypto.randomUUID()
  if (form === reply) form.subject = 'Your Shoreline Stack inquiry · ' + number.value
}
watch(() => props.inquiry.id, () => {
  syncSettings()
  freshDraft(note)
  freshDraft(reply)
  writingNote.value = false
}, { immediate: true })
function save() {
  if (!busy.value) settings.transform(data=>Object.fromEntries(Object.entries(data).filter(([key,value])=>key==="status" || value!==props.inquiry[key]))).patch(endpoint.value, { preserveScroll: true, onSuccess: syncSettings })
}
function createCustomer() {
  if (!busy.value) customer.post(endpoint.value + '/customer', { preserveScroll: true, onSuccess: syncSettings })
}
function submit(form) {
  if (busy.value) return
  form.post(endpoint.value + (form === note ? '/notes' : '/reply'), {
    preserveScroll: true, onSuccess: () => freshDraft(form),
  })
}
function reuse(entry) {
  reply.subject = entry.subject
  reply.body = entry.body
  writingNote.value = false
  nextTick(() => document.getElementById('reply-body')?.focus())
}
</script>

<template>
  <Head :title="number + ' | Shoreline Stack'" />
  <main class="wrap py-10">
    <Link class="row back" href="/admin?view=inquiries"><ArrowLeft :size="16"/> All inquiries</Link>
    <div class="row spread title">
      <div class="row"><h1>{{ number }}</h1><span class="pill">{{ label(inquiry.status) }}</span></div>
    </div>
    <div class="columns">
      <section class="card request">
        <div class="row spread">
          <span class="kicker">{{ label(inquiry.type) }}</span>
          <small>{{ date(inquiry.created_at) }}</small>
        </div>
        <h2>{{ inquiry.name }}</h2>
        <a :href="'mailto:' + encodeURIComponent(inquiry.email).replace('%40','@')">{{ inquiry.email }}</a>
        <p class="copy">{{ inquiry.message }}</p>
        <div v-if="inquiry.preferred_at" class="row hint">
          <CalendarClock :size="18"/> Requested {{ date(inquiry.preferred_at) }} via {{ inquiry.platform }}
        </div>

        <form class="workflow" data-testid="inquiry-settings" @submit.prevent="save">
          <label>Assigned employee
            <select v-model="settings.employee_id" :disabled="busy">
              <option :value="null">Unassigned</option>
              <option v-if="inquiry.employee_id && !employees.some(e=>e.id===inquiry.employee_id)" :value="inquiry.employee_id" disabled>Inactive employee</option>
              <option v-for="person in employees" :key="person.id" :value="person.id">{{person.name}}</option>
            </select>
          </label>
          <label>Status
            <select v-model="settings.status" :disabled="busy">
              <option v-for="status in statuses" :key="status" :value="status">{{ label(status) }}</option>
            </select>
          </label>
          <div class="row links">
            <Link v-if="assigned" :href="'/admin/customers/' + assigned.id">View customer →</Link>
            <template v-else>
              <button v-if="!match && !linking" type="button" class="btn secondary small" :disabled="busy || settings.isDirty" @click="createCustomer">
                <UserPlus :size="16"/> Create customer &amp; send setup link
              </button>
              <button type="button" class="btn secondary small" :disabled="busy" @click="linking=!linking; settings.user_id=null">{{linking?'Cancel link':'Link existing customer'}}</button>
              <small v-if="match">Existing account found for {{match.email}}</small>
              <label v-if="linking">Customer
                <select v-model="settings.user_id" :disabled="busy" @change="customer.clearErrors()">
                  <option :value="null">Choose a customer</option>
                  <option v-for="person in accounts" :key="person.id" :value="person.id" :disabled="!person.is_active">{{person.organization?.name || person.name}} · {{person.email}}</option>
                </select>
              </label>
            </template>
          </div>
          <div class="row workflow-actions">
            <template v-if="settings.isDirty">
              <button class="btn small" :disabled="busy">Save changes</button>
              <button type="button" class="btn secondary small" :disabled="busy" @click="syncSettings">Cancel</button>
            </template>
            <button v-else-if="nextStep" type="button" class="btn small" :disabled="busy" @click="advance">{{nextStep[0]}} →</button>
            <Link v-else-if="estimateId && inquiry.status==='estimate_sent' && assigned && inquiry.project_id" class="btn small"
              :href="'/work?customer='+assigned.id+'&project='+inquiry.project_id+'&tab=estimates&detail=estimate-'+estimateId">View estimate →</Link>
          </div>
          <small v-for="error in {...settings.errors, ...customer.errors}" :key="error" role="alert">{{error}}</small>
        </form>
      </section>

      <section class="card row spread project" aria-labelledby="project-title">
        <div>
          <h2 id="project-title">Project</h2>
          <template v-if="linkedProject">
            <h3>{{linkedProject.title}}</h3>
            <div class="row">
              <small>Project #{{linkedProject.id}}</small>
              <span class="pill">{{label(linkedProject.status)}}</span>
              <small v-if="linkedProject.start_date">Start date · {{linkedProject.start_date}}</small>
            </div>
          </template>
          <p v-else-if="inquiry.project_id">Linked project unavailable.</p>
          <p v-else-if="guest && canBegin">We’ll create a customer record for <strong>{{inquiry.name}}</strong> ({{inquiry.email}}) and open an estimate with the title and scope filled in. We’ll email the customer a password setup link now. The estimate stays private until you send it.</p>
          <p v-else-if="!assigned && match">This email matches an existing account. Confirm the customer using Link existing customer above before creating an estimate.</p>
          <p v-else-if="!assigned">No project linked yet.</p>
          <p v-else-if="!assigned.is_active">This customer account is inactive.</p>
          <p v-else-if="canBegin">We’ll open an estimate with the title and scope filled in for your review.</p>
          <p v-else>No project linked yet.</p>
        </div>
        <small v-if="settings.isDirty">Save or cancel your changes to continue.</small>
        <div v-else class="row">
          <Link v-if="assigned && linkedProject" class="btn small secondary" :href="'/work?customer='+assigned.id+'&project='+linkedProject.id+'&inquiry='+inquiry.id">View project →</Link>
          <Link v-if="estimateId && (!linkedProject || inquiry.status==='estimating')" class="btn small" :href="'/work/estimates/'+estimateId">View estimate →</Link>
          <button v-if="canBegin"  class="btn small" :disabled="busy" @click="beginEstimate">
            <FilePlus2 :size="17"/> {{starter.processing?'Opening estimate…':'Create estimate'}}
          </button>
          <Link v-if="assigned?.is_active && !inquiry.project_id && !hasEstimate" class="btn small secondary" :href="'/work/projects/link?customer='+assigned.id+'&inquiry='+inquiry.id">Add to existing project</Link>
        </div>
        <small v-for="error in starter.errors" role="alert">{{error}}</small>
      </section>

      <section class="card composer">
        <div class="row modes">
          <button class="row" :aria-pressed="!writingNote" @click="writingNote = false"><Mail :size="17"/> Reply by email</button>
          <button class="row" :aria-pressed="writingNote" @click="writingNote = true"><LockKeyhole :size="16"/> Add note</button>
        </div>
        <form v-show="!writingNote" data-testid="inquiry-reply" @submit.prevent="submit(reply)">
          <small>To <strong>{{ inquiry.email }}</strong></small>
          <label>Subject<input v-model="reply.subject" maxlength="200" required :disabled="busy"></label>
          <label>Message<textarea id="reply-body" v-model="reply.body" rows="5" maxlength="10000" required :disabled="busy"/></label>
          <small v-for="error in reply.errors" :key="error" role="alert">{{ error }}</small>
          <div class="row spread">
            <small v-if="mailpit">Local preview only. <a href="http://127.0.0.1:8025/" target="_blank" rel="noopener">Open Mailpit inbox ↗</a></small>
            <small v-else-if="simulatedMail">Simulation only. No email will be sent.</small>
            <button class="btn small" :disabled="busy || !reply.body.trim() || !reply.subject.trim()"><Send :size="16"/> Send email</button>
          </div>
        </form>
        <form v-show="writingNote" data-testid="inquiry-note" @submit.prevent="submit(note)">
          <small>Only administrators can read these notes.</small>
          <label>Internal note<textarea v-model="note.body" rows="5" maxlength="10000" required :disabled="busy"/></label>
          <small v-for="error in note.errors" :key="error" role="alert">{{ error }}</small>
          <button class="btn small" :disabled="busy || !note.body.trim()">Save note</button>
        </form>
      </section>

      <section class="card">
        <h2>Activity</h2>
        <ol>
          <li v-for="entry in history" :key="entry.id">
            <component :is="entry.type === 'reply' ? Mail : entry.type === 'note' ? LockKeyhole : History" :size="18"/>
            <div class="row spread">
              <strong>{{ entry.type === 'reply' ? 'Email reply' : entry.type === 'note' ? 'Internal note' : 'Inquiry updated' }}</strong>
              <small>{{ date(entry.created_at) }}</small>
            </div>
            <small>{{ entry.author }}<template v-if="entry.recipient"> → {{ entry.recipient }}</template></small>
            <small v-if="entry.delivery" :class="{ failed: entry.delivery === 'failed' }">{{ delivery[entry.delivery] }}</small>
            <strong v-if="entry.subject">{{ entry.subject }}</strong>
            <p class="copy">{{ entry.body }}</p>
            <button v-if="entry.type==='note'" type="button" class="row delete-note" :disabled="busy" @click="deleteNote(entry.id)"><Trash2 :size="15"/> Delete note</button>
            <button v-if="entry.delivery === 'failed' && !reply.body" :disabled="busy" @click="reuse(entry)">Copy to reply</button>
          </li>
          <li v-if="inquiry.admin_notes"><LockKeyhole :size="18"/><strong>Earlier internal notes</strong><p class="copy">{{ inquiry.admin_notes }}</p>
            <button type="button" class="row delete-note" :disabled="busy" @click="deleteNote('original')"><Trash2 :size="15"/> Delete note</button>
          </li>
          <li class="row spread"><Mail :size="18"/><strong>Inquiry received</strong><small>{{ date(inquiry.created_at) }}</small></li>
        </ol>
      </section>
    </div>
    <div v-if="notice" :key="notice + history[0]?.id" class="hint notice" role="status">{{ notice }}</div>
  </main>
</template>

<style scoped>
main{overflow-wrap:anywhere;font-size:15px}
.row{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.spread{justify-content:space-between}
.back{width:fit-content;font-size:14px}
.title{margin:16px 0 24px}
h1{margin:0;font-size:clamp(30px,4vw,44px)}
h2{margin:0;font-size:22px}
.pill,.hint{color:var(--sea);background:var(--sky);font-weight:750;border-radius:10px;padding:10px 14px;font-size:14px}
.pill{border-radius:20px;padding:4px 12px;font-size:13px}
.columns{display:grid;grid-template-columns:minmax(0,1fr);gap:20px;align-items:start}
.request .workflow{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:center;gap:16px;border:0;border-radius:0;border-top:1px solid var(--line);margin-top:22px;padding:18px 0 0}
.workflow label,.workflow select{min-width:0;width:100%}
.workflow [role=alert]{grid-column:1/-1}
.workflow-actions{justify-content:flex-end}
.project{gap:18px}
.project>div:first-child{width:100%}
.project>div.row{margin-left:auto}
.project h3{font-size:18px;font-weight:650;margin:10px 0 6px}
.project p{margin-top:6px}
@media(max-width:1000px){.workflow-actions{justify-self:end}}
.links>a{font-weight:650;color:var(--sea)}
.card,form{border-radius:16px;border:1px solid var(--line);padding:clamp(16px,2vw,26px);background:var(--paper)}
form{grid-template-columns:minmax(0,1fr);font-size:14px}
.request h2{margin:16px 0 4px;font-size:26px}
.copy{white-space:pre-wrap;margin:10px 0 0}
.request .copy{border-top:1px solid var(--line);margin-top:18px;padding-top:18px;color:var(--ink)}
.hint{margin-top:18px}
.modes{gap:18px;border-bottom:1px solid var(--line)}
.modes button{font-size:14px;color:var(--text);border-bottom:2px solid transparent;padding-bottom:12px;gap:6px}
.modes [aria-pressed=true]{color:var(--sea);border-color:var(--sea)}
.composer form{border:none;padding:16px 0 0;gap:12px}
.composer .btn{margin-left:auto}
button:disabled{opacity:.55;cursor:default}
ol{margin-top:20px}
li{position:relative;padding:0 0 24px 30px;margin-left:10px;border-left:1px solid var(--line)}
li:last-child{border-color:transparent;padding-bottom:0}
li>svg{position:absolute;top:0;left:-15px;background:var(--sky);color:var(--sea);border-radius:50%;width:30px;height:30px;padding:6px}
.delete-note{margin-top:8px;font-size:14px;gap:5px;color:var(--alert)}
.delete-note:hover{text-decoration:underline}
.failed{color:var(--alert);font-weight:750}
.notice{position:fixed;bottom:16px;right:4%;max-width:min(92%,420px);border:1px solid var(--line);box-shadow:0 3px 18px #0a30731a;pointer-events:none;animation:fade .3s 6s forwards}
@keyframes fade{to{opacity:0;visibility:hidden}}
@media(max-width:1000px){.columns{grid-template-columns:minmax(0,1fr);gap:14px}.request .workflow{grid-template-columns:minmax(0,1fr)}}
@media(max-width:390px){.modes{gap:10px}.modes button{font-size:13px}}
</style>
