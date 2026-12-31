<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { ArrowUpRight, BriefcaseBusiness, CalendarDays, Check, FileText, ReceiptText } from 'lucide-vue-next'

import StripePreview from './StripePreview.vue'
import SensitiveData from './SensitiveData.vue'
import ProjectCollaboration from './ProjectCollaboration.vue'
import ServiceLines from './ServiceLines.vue'
import ServiceBreakdown from './ServiceBreakdown.vue'

const props = defineProps(['stripeSandbox','isAdmin', 'customers', 'customer', 'inquiry', 'estimates', 'projects', 'statuses', 'notice', 'catalog', 'drafts', 'warrantyInvoices'])
const page = usePage()
const views = {estimates:'Estimates', projects:'Projects', invoices:'Invoices'}
const view = computed(() => {
  const tab = new URL(page.url, location.origin).searchParams.get('view')
  return !props.isAdmin && Object.hasOwn(views, tab) ? tab : null
})
const title = computed(() => views[view.value] ?? 'Estimates & projects')
const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
const money = cents => usd.format(cents / 100)
const date = value => new Date(value.slice(0, 10) + 'T12:00:00').toLocaleDateString('en-US', { dateStyle: 'medium' })
const statusText = value => value.replaceAll('_', ' ')
const selected = ref(Number(new URLSearchParams(location.search).get('project')) || null)
const project = computed(() => props.projects.find(p => p.id === selected.value) ?? props.projects[0])
const openEstimates = computed(() => props.estimates.filter(e => e.status === 'pending'))
const history = computed(() => props.estimates.filter(e => e.project_id === project.value?.id && e.status !== 'pending'))
const accepted = computed(() => history.value.filter(e => e.status === 'accepted'))
const target = computed(() => accepted.value.map(e => e.due_date).sort().at(-1))
const addingCustomer = ref(false)
const nameInput = ref(null)
const personForm = useForm({name:'', email:'', phone:'', title:'', start_date:'', production_url:'', preview_url:'', return_to:'work'})
function toggleCustomer() {
  addingCustomer.value = !addingCustomer.value
  personForm.reset()
  personForm.clearErrors()
  if (addingCustomer.value) nextTick(() => nameInput.value?.focus())
}
function createCustomer() {
  // Remount on success so project, inquiry and invoice forms belong to the new customer.
  personForm.post('/admin/customers', {
    preserveState: 'errors',
    preserveScroll: true,
    onSuccess: () => nextTick(() => document.querySelector(personForm.title ? '[data-testid="estimate-form"] input[name=title]' : '[data-testid="new-project"] input')?.focus()),
  })
}
const newProject = useForm({user_id:props.customer?.id, inquiry:props.inquiry?.id ?? null, title:'', request_id:crypto.randomUUID()})
const projectName = id => props.projects.find(p => p.id === id)?.title
function chooseProject(id) {
  selected.value = id
  if (!estimate.isDirty) estimate.defaults('project_id', id).reset('project_id')
}
const total = list => list.reduce((sum, entry) => sum + Number(entry.amount_cents), 0)
const invoices = computed(() => project.value?.payments ?? [])
const recorded = computed(() => (props.warrantyInvoices ?? []).filter(item => item.project_id === project.value?.id))
const outstanding = computed(() => total(invoices.value.filter(item => !item.paid_at)))
const unbilled = computed(() => total(accepted.value) - total(invoices.value) + invoices.value.reduce((sum,i)=>sum+Number(i.tax_cents ?? 0),0))
const customerLink = id => router.get('/work', id ? { customer: id } : {})
const estimate = useForm({
  project_id: props.inquiry ? null : project.value?.id ?? null,
  user_id: props.customer?.id, inquiry_id: props.inquiry?.id ?? null, title: '', scope: '',
  terms: '', due_date: '', amount: '', lines: [], request_id: crypto.randomUUID()
})
// Keep separate drafts so switching projects never transfers an invoice or message.
const localForms = new Map()
const draft = computed(() => {
  const { id, status } = project.value
  if (!localForms.has(id)) localForms.set(id, {
    editing: reactive({ id: null, version: null, baseline: '' }),
    details: useForm({start_date: project.value.start_date ?? ''}),
    update: useForm({ status, body: '', request_id: crypto.randomUUID() }),
    invoice: useForm({ estimate_id:null, tax_amount:'', tax_basis:'', tax_treatment:'', tax_jurisdiction:'', tax_confirmed:false, label: '', amount: '', credit_label:'', credit_amount:'', lines: [], invoice_url: '', request_id: crypto.randomUUID() })
  })
  return localForms.get(id)
})
const cancellation = useForm({version:null})
function cancelDraft(item) {
  if (!window.confirm('Cancel this private draft? It will be removed from the active list.')) return
  const state = draft.value
  cancellation.version = item.version
  cancellation.post('/admin/invoice-drafts/'+item.id+'/cancel',{
    preserveScroll:true, onSuccess:()=>{if (state.editing.id === item.id) clearInvoice(state)}
  })
}
const reference = (type,id) => 'SS-'+type+'-'+String(id).padStart(6,'0')
const savedDrafts = computed(() => (props.drafts ?? []).filter(item => item.project_id === project.value?.id && (!item.status || item.status === 'draft')))
const canInvoice = computed(() => props.isAdmin && props.customer?.is_active && project.value?.status !== 'cancelled')
const noCharge = computed(() => draft.value.invoice.lines.length > 0 && draft.value.invoice.amount === '0.00')
const fingerprint = form => JSON.stringify([form.estimate_id, form.label, form.lines, form.credit_label, form.credit_amount])
const changed = computed(() => draft.value.editing.id && fingerprint(draft.value.invoice) !== draft.value.editing.baseline)
const stale = computed(() => {
  const { id, version } = draft.value.editing
  return id && !savedDrafts.value.some(item => item.id === id && item.version === version)
})
function clearInvoice(state) {
  state.invoice.reset().clearErrors()
  state.invoice.request_id = crypto.randomUUID()
  Object.assign(state.editing, { id: null, version: null, baseline: '' })
}
function openDraft(item = null) {
  const state = draft.value
  const { invoice, editing } = state
  if (invoice.processing) return
  const dirty = (editing.id ? changed.value : invoice.label || invoice.amount || invoice.lines.length)
    || invoice.invoice_url || invoice.tax_amount || invoice.tax_basis || invoice.tax_treatment || invoice.tax_jurisdiction || invoice.tax_confirmed
  if (dirty && !window.confirm('Discard the current invoice edits and tax review?')) return
  clearInvoice(state)
  if (!item) return
  invoice.estimate_id = item.estimate_id ?? null
  invoice.label = item.label
  invoice.credit_label = item.credit_label ?? ''
  invoice.credit_amount = item.credit_cents ? (item.credit_cents/100).toFixed(2) : ''
  invoice.lines = item.lines.map(line => ({
    service_id: Number(line.service_id), quantity: Number(line.quantity),
    rate: (line.rate_cents / 100).toFixed(2), description: line.description ?? '', warranty: Boolean(line.warranty)
  }))
  invoice.amount = (item.amount_cents / 100).toFixed(2)
  Object.assign(editing, { id: item.id, version: item.version, baseline: fingerprint(invoice) })
}
const review = ref(null)
const paymentForm = ref(null)
function estimateBalance(offer) {
  return offer.amount_cents - invoices.value.filter(i=>i.estimate_id===offer.id).reduce((sum,i)=>sum+i.amount_cents-(i.tax_cents??0),0)
}
onMounted(() => {
  const id = Number(new URLSearchParams(location.search).get('draft'))
  if (!props.isAdmin || !id || !project.value || !canInvoice.value) return
  const item = savedDrafts.value.find(d=>d.id===id)
  if (!item) return
  openDraft(item)
  nextTick(()=>paymentForm.value?.scrollIntoView({block:'start'}))
})
function approveInvoice() {
  review.value.close()
  if (noCharge.value) recordNoCharge()
  else requestPayment()
}
function saveDraft() {
  const state = draft.value
  const { invoice, editing } = state
  if (invoice.processing || stale.value || !invoice.lines.length) return
  const project_id = project.value.id
  invoice.transform(({label, estimate_id, lines, credit_label, credit_amount, request_id}) => ({
    label, estimate_id, lines, credit_label, credit_amount, project_id, ...(editing.id ? {version: editing.version} : {request_id})
  }))
  const options = {preserveScroll:true, onSuccess: () => clearInvoice(state)}
  if (editing.id) invoice.patch('/admin/invoice-drafts/' + editing.id, options)
  else invoice.post('/admin/invoice-drafts', options)
}
function requestPayment() {
  const state = draft.value
  const { invoice, editing } = state
  if (invoice.processing || changed.value || stale.value || noCharge.value || unbilled.value <= 0 || Number(invoice.amount) <= 0) return
  invoice.transform(data => editing.id ? {...data, draft_id: editing.id, draft_version: editing.version} : data)
    .post('/work/projects/' + project.value.id + '/payments', {
      preserveScroll:true, onSuccess: () => clearInvoice(state)
    })
}
function recordNoCharge() {
  const state = draft.value
  const { invoice, editing } = state
  if (!editing.id || invoice.processing || changed.value || stale.value || !noCharge.value) return
  invoice.transform(() => ({version:editing.version}))
    .post('/admin/invoice-drafts/' + editing.id + '/record', {
      preserveScroll:true, onSuccess: () => clearInvoice(state)
    })
}
const decision = useForm({ decision: '' })
const settlement = useForm({})
function decide(id, value) {
  decision.decision = value
  decision.post('/work/estimates/' + id + '/decision', { onSuccess: () => { chooseProject(props.estimates.find(e => e.id === id)?.project_id) } })
}
function requireTaxReview(event) {
  if (event.target.name !== 'tax_confirmed') draft.value.invoice.tax_confirmed = false
}
function submit(form, path) {
  form.post('/work/' + path, {
    preserveScroll: true,
    onSuccess: page => {
      const status = form.status
      form.reset()
      form.request_id = crypto.randomUUID()
      if (status) form.status = status
      if (form === estimate || form === newProject) {
        const id = Number(new URL(page.url,location.origin).searchParams.get('project')) || props.projects[0]?.id
        selected.value = id
        if (form === estimate || !estimate.isDirty) {
          estimate.defaults({project_id:id, inquiry_id:form === estimate ? null : props.inquiry?.id ?? null, request_id:crypto.randomUUID()})
          estimate.reset()
        }
      }
    },
  })
}
</script>

<template>
  <Head :title="title + ' | Shoreline Stack'" />
  <main class="wrap py-10">
    <div class="row">
      <div>
        <div class="eyebrow">{{ isAdmin ? 'Administration' : 'Customer portal' }}</div>
        <h1>{{ title }}</h1>
      </div>
      <div v-if="isAdmin" class="customer-picker">
      <label class="picker">Customer
        <select name="customer" :disabled="personForm.processing" :value="customer?.id ?? ''" @change="customerLink($event.target.value)">
          <option value="">Choose a customer</option>
          <option v-for="person in customers" :key="person.id" :value="person.id">
            {{ person.name }} · {{ person.email }}{{ person.is_active ? '' : ' (inactive)' }}
          </option>
        </select>
      </label>
      <button type="button" class="btn small secondary" :disabled="personForm.processing" :aria-expanded="addingCustomer" aria-controls="new-customer" @click="toggleCustomer">{{addingCustomer ? 'Cancel' : 'New Customer'}}</button>
      </div>
      <Link v-else class="btn small" href="/requests/create">Request new work <ArrowUpRight :size="16" /></Link>
    </div>
    <form v-if="isAdmin && addingCustomer" id="new-customer" class="placeholder grid gap-4" @submit.prevent="createCustomer">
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
      <small>No email is sent. The customer can set a password using Forgot password.</small>
      <small v-if="customer">Creating a customer switches workspaces and clears unsaved forms for {{customer.name}}.</small>
      <div v-for="(message, field) in personForm.errors" :key="field" role="alert">{{message}}</div>
      <button class="btn small justify-self-start" :disabled="personForm.processing">{{personForm.title ? 'Create customer and project' : 'Create customer'}}</button>
    </form>
    <p v-if="notice" role="status"><Check :size="18" />{{ notice }}</p>
    <div v-for="message in decision.errors" role="alert">{{ message }}</div>
    <div v-if="isAdmin && !customer" class="empty">
      <BriefcaseBusiness :size="32" />
      <h2>Choose a customer to get started</h2>
      <p>Prepare an estimate, share progress or request a payment.</p>
      <Link href="/admin?view=customers">Manage customers →</Link>
    </div>
    <template v-else>
      <section class="project-picker">
        <div class="row">
          <h2 v-if="!view"><BriefcaseBusiness />Projects</h2>
          <label v-if="projects.length" class="picker">Selected project
            <select name="project" :value="project.id" @change="chooseProject(Number($event.target.value))">
              <option v-for="item in projects" :key="item.id" :value="item.id">#{{ item.id }} · {{ item.title }}</option>
            </select>
          </label>
        </div>
        <form v-if="isAdmin && customer.is_active" class="row" data-testid="new-project" @submit.prevent="submit(newProject,'projects')">
          <label class="grow">New project name<input name="title" v-model.trim="newProject.title" maxlength="160" placeholder="e.g. Customer portal" required></label>
          <button class="btn small" :disabled="newProject.processing || !newProject.title">Create project</button>
          <div v-for="message in newProject.errors" role="alert">{{ message }}</div>
        </form>
      </section>
      <div v-if="!view || view==='estimates'" class="layout" :class="{ single: !isAdmin }">
        <section>
          <h2><FileText />{{ isAdmin ? 'Awaiting a decision' : 'Estimates for review' }}</h2>
          <p v-if="!openEstimates.length" class="placeholder">No estimates awaiting review.</p>
          <article v-for="offer in openEstimates" :key="offer.id">
            <small>Estimate #{{ offer.id }} · {{ projectName(offer.project_id) }}</small>
            <div class="row"><h3>{{ offer.title }}</h3><em>{{ money(offer.amount_cents) }} before applicable tax</em></div>
            <p class="copy">{{ offer.scope }}</p>
            <ServiceBreakdown :lines="offer.lines" />
            <strong>Payment terms</strong>
            <p class="copy">{{ offer.terms }}</p>
            <small>Estimated completion · {{ date(offer.due_date) }}</small>
            <div v-if="!isAdmin" class="actions">
              <button class="btn small" :disabled="decision.processing" @click="decide(offer.id, 'accepted')">Accept estimate</button>
              <button class="btn small secondary" :disabled="decision.processing" @click="decide(offer.id, 'declined')">Decline estimate</button>
            </div>
          </article>
          <details v-if="history.length">
            <summary>Estimate history for {{ project.title }} ({{ history.length }})</summary>
            <div v-for="offer in history" :key="offer.id" class="entry">
              <div class="row"><strong>#{{ offer.id }} · {{ offer.title }}</strong><span class="badge">{{ offer.status }}</span></div>
              <small>{{ money(offer.amount_cents) }} · {{ date(offer.due_date) }}</small>
              <p class="copy">{{ offer.scope }}</p>
              <ServiceBreakdown :lines="offer.lines" />
              <small class="copy">{{ offer.terms }}</small>
            </div>
          </details>
        </section>
        <form v-if="isAdmin && customer?.is_active" data-testid="estimate-form" @submit.prevent="submit(estimate, 'estimates')">
          <h2>New estimate</h2>
          <label>Project for this estimate
            <select name="project_id" v-model="estimate.project_id">
              <option :value="null">{{inquiry ? 'Use inquiry project or create one' : 'Create project from estimate title'}}</option>
              <option v-for="item in projects.filter(p=>p.status !== 'cancelled')" :key="item.id" :value="item.id">#{{item.id}} · {{item.title}}</option>
            </select>
          </label>
          <small v-if="estimate.project_id">Approval adds this amount to the existing project budget.</small>
          <div v-if="inquiry" class="placeholder">
            <strong>Request #{{ inquiry.id }} · {{ inquiry.type }}</strong>
            <p class="copy">{{ inquiry.message }}</p>
          </div>
          <label>Estimate title<input name="title" v-model="estimate.title" maxlength="160" required></label>
          <label>Scope of work<textarea name="scope" v-model="estimate.scope" maxlength="4000" rows="3" required></textarea></label>
          <ServiceLines :catalog="catalog" :form="estimate" />
          <div class="pair">
            <label>Amount (USD)<input name="amount" v-model="estimate.amount" :readonly="estimate.lines.length > 0" inputmode="decimal" placeholder="0.00" required></label>
            <label>Estimated completion<input name="due_date" v-model="estimate.due_date" type="date" required></label>
          </div>
          <label>Payment terms<textarea name="terms" v-model="estimate.terms" maxlength="4000" rows="2" required></textarea></label>
          <div v-for="message in estimate.errors" role="alert">{{ message }}</div>
          <button class="btn" :disabled="estimate.processing">Send estimate</button>
        </form>
        <p v-else-if="isAdmin">This customer account is inactive.</p>
      </div>
      <section v-if="view!=='estimates'" class="projects">
        <p v-if="!project" class="placeholder">No projects yet.</p>
        <template v-else>
          <div class="overview">
            <div>
              <small>Project #{{ project.id }}</small>
              <h3>{{ project.title }}</h3>
              <span class="badge">{{ statusText(project.status) }}</span>
            </div>
            <div><small>Estimated completion</small><strong class="flex items-center gap-2"><CalendarDays :size="16" />{{ target ? date(target) : 'Not set' }}</strong></div>
            <div><small>Approved before tax</small><strong>{{ money(total(accepted)) }}</strong></div>
            <div><small>Unpaid invoices</small><strong>{{ money(outstanding) }}</strong></div>
          </div>
          <template v-if="view!=='invoices'">
          <ServiceBreakdown v-for="offer in accepted"  :key="offer.id" :lines="offer.lines" :title="`Approved services · #${offer.id}`" />
          <p v-if="project.start_date">Start date · {{ date(project.start_date) }}</p>
          <details v-if="isAdmin" :key="'details-'+project.id">
            <summary>Project schedule</summary>
            <form @submit.prevent="draft.details.patch('/work/projects/'+project.id,{preserveScroll:true})">
              <label>Start date (visible to customer)<input type="date" v-model="draft.details.start_date"></label>
              <div v-for="message in draft.details.errors" role="alert">{{ message }}</div>
              <button class="btn small" :disabled="draft.details.processing">Save project details</button>
            </form>
          </details>
          <SensitiveData v-if="isAdmin" :key="'private-'+project.id" :project-id="project.id" />
          <ProjectCollaboration :key="'collab-'+project.id" :project="project" :is-admin="isAdmin" :can-edit="!!customer.is_active" />
          </template>
          <div class="layout" :class="{ single: view }" :key="project.id">
            <section v-if="view!=='invoices'">
              <h3>Project updates</h3>
              <form v-if="isAdmin && customer.is_active" data-testid="update-form" @submit.prevent="submit(draft.update, 'projects/' + project.id + '/updates')">
                <label>Project status<select name="status" v-model="draft.update.status">
                  <option v-for="status in statuses" :key="status" :value="status">{{ statusText(status) }}</option>
                </select></label>
                <label>Update for customer<textarea name="body" v-model="draft.update.body" maxlength="4000" rows="3" required></textarea></label>
                <div v-for="message in draft.update.errors" role="alert">{{ message }}</div>
                <button class="btn small" :disabled="draft.update.processing">Post update</button>
              </form>
              <p v-if="!project.updates.length">No updates posted yet.</p>
              <div v-for="update in project.updates" :key="update.id" class="entry">
                <small>{{ date(update.created_at) }} · {{ statusText(update.status) }}</small>
                <p class="copy">{{ update.body }}</p>
              </div>
            </section>
            <section v-if="view!=='projects'">
              <h3 class="flex gap-2 items-center"><ReceiptText :size="20" />Invoices</h3>
              <div v-if="isAdmin && savedDrafts.length" data-testid="invoice-drafts" class="saved-drafts">
                <strong>Private drafts</strong>
                <small v-for="error in cancellation.errors" role="alert">{{error}}</small>
                <div v-for="item in savedDrafts" :key="item.id" class="entry">
                  <div class="row"><b>{{item.label}}</b><strong>{{money(item.amount_cents)}}</strong></div>
                  <StripePreview v-if="stripeSandbox && canInvoice && item.amount_cents > 0" :key="item.id+'-'+item.version" :draft="item" />
                  <small>{{item.source==='api'?'API':'Admin'}} · Version {{item.version}} · {{date(item.updated_at)}}</small>
                  <div class="row">
                    <details>
                      <summary>Review {{item.lines.length}} {{item.lines.length===1?'service':'services'}}</summary>
                      <ServiceBreakdown :lines="item.lines" :invoice="item" />
                    </details>
                    <button type="button" :disabled="cancellation.processing || draft.invoice.processing" @click="cancelDraft(item)">Cancel draft</button>
                    <button v-if="canInvoice" class="btn small secondary" type="button"  :disabled="draft.invoice.processing" @click="openDraft(item)">Open draft</button>
                  </div>
                </div>
              </div>
              <form v-if="canInvoice" ref="paymentForm" data-testid="payment-form" @input="requireTaxReview" @submit.prevent="review.showModal()">
                <small v-if="unbilled <= 0">Fully billed. Add services and apply warranty coverage or full credit to record no-charge work.</small>
                <div v-if="draft.editing.id" class="row">
                  <strong>Editing draft #{{draft.editing.id}} · Version {{draft.editing.version}}</strong>
                  <button type="button" :disabled="draft.invoice.processing" @click="openDraft()">Cancel editing</button>
                </div>
                <label>Approved estimate
                  <select name="estimate_id" v-model="draft.invoice.estimate_id" @change="draft.invoice.tax_confirmed=false">
                    <option :value="null">Entire project</option>
                    <option v-for="offer in accepted" :key="offer.id" :value="offer.id">#{{offer.id}} · {{offer.title}} · {{money(estimateBalance(offer))}} unbilled</option>
                  </select>
                </label>
                <label>Invoice label<input name="label" v-model="draft.invoice.label" maxlength="100" placeholder="Deposit" required></label>
                <ServiceLines invoice :key="draft.invoice.request_id" :catalog="catalog" :form="draft.invoice" @changed="draft.invoice.tax_confirmed = false" />
                <label>Subtotal before tax (USD)<input name="amount" v-model="draft.invoice.amount" :readonly="draft.invoice.lines.length > 0" inputmode="decimal" placeholder="0.00" required></label>
                <small>{{ money(unbilled) }} remaining to invoice</small>
                <div class="draft-tools">
                  <button class="btn small secondary" type="button" :disabled="draft.invoice.processing || stale || !draft.invoice.lines.length || !draft.invoice.label.trim() || (draft.editing.id && !changed) || (unbilled <= 0 && !noCharge)" @click="saveDraft">Save draft</button>
                  <small>Drafts save the label, service lines and credits. Saving clears tax details and the payment link. Customers cannot see drafts.</small>
                  <small v-if="stale" role="alert">This draft has changed or is no longer available. Reopen the latest version or cancel editing.</small>
                  <small v-else-if="changed" role="status">Save your changes and reopen the draft to continue.</small>
                  <div v-for="message in draft.invoice.errors" role="alert">{{ message }}</div>
                </div>
                <template v-if="noCharge">
                  <strong>Fully credited · $0.00 due</strong>
                  <small v-if="!draft.editing.id">Save this draft and reopen it to record the no-charge work.</small>
                  <template v-else-if="!changed && !stale">
                    <small>This adds a no-charge invoice to the customer portal. No email or payment request will be sent.</small>
                    <button class="btn small" :disabled="draft.invoice.processing || draft.invoice.amount !== '0.00'">Record no-charge invoice</button>
                  </template>
                </template>
                <template v-else-if="unbilled > 0">
                <strong>Sales tax review</strong>
                <small>Review each service on the hosted invoice. Use separate invoices for different jurisdictions. Copy the tax shown on the invoice.</small>
                <label>Tax jurisdiction<input name="tax_jurisdiction" v-model="draft.invoice.tax_jurisdiction" placeholder="Country, state and locality" maxlength="100" required></label>
                <label>Tax treatment<select name="tax_treatment" v-model="draft.invoice.tax_treatment" required>
                  <option value="" disabled>Select after review</option>
                  <option value="taxable">Taxable</option>
                  <option value="mixed">Mixed · itemized on invoice</option>
                  <option value="nontaxable">Nontaxable service</option>
                  <option value="exempt">Exempt customer · evidence on file</option>
                  <option value="no_collection">No collection obligation confirmed</option>
                </select></label>
                <label>Sales tax (USD)<input name="tax_amount" v-model="draft.invoice.tax_amount" inputmode="decimal" placeholder="Enter 0 if none" required></label>
                <label>Private rationale or evidence reference<textarea name="tax_basis" v-model="draft.invoice.tax_basis" minlength="5" maxlength="500" required placeholder="Record the service classification or certificate reference. Omit tax IDs."></textarea></label>
                <strong v-if="draft.invoice.amount && draft.invoice.tax_amount">Total due {{money(Math.round(Number(draft.invoice.amount)*100)+Math.round(Number(draft.invoice.tax_amount)*100))}}</strong>
                <label>Stripe invoice URL<input name="invoice_url" type="url" v-model="draft.invoice.invoice_url" maxlength="2048" required></label>
                <label class="flex items-start gap-2"><input type="checkbox" name="tax_confirmed" style="width:auto" v-model="draft.invoice.tax_confirmed" required>I verified the service location, tax treatment and total against the hosted invoice.</label>
                <button class="btn small" :disabled="draft.invoice.processing || changed || stale">Request payment</button>
                </template>
              </form>
              <dialog v-if="canInvoice" ref="review" aria-label="Invoice review">
                <h2>Review invoice</h2>
                <p>{{ customer.name }} · {{customer.email}}</p>
                <p>{{project.title}} · {{draft.invoice.estimate_id ? 'Estimate #'+draft.invoice.estimate_id : 'Entire project'}}</p>
                <strong>{{draft.invoice.label}}</strong>
                <p v-for="(line,index) in draft.invoice.lines" :key="index">{{line.quantity}} × {{catalog.find(s=>s.id===line.service_id)?.name}} · {{money(Math.round(Number(line.rate)*100))}} {{line.warranty?'· Warranty':''}} {{line.description}}</p>
                <p v-if="draft.invoice.credit_label">{{draft.invoice.credit_label}} · −{{money(Math.round(Number(draft.invoice.credit_amount)*100))}}</p>
                <p v-if="!noCharge">After credits {{money(Math.round(Number(draft.invoice.amount)*100))}} · Tax {{money(Math.round(Number(draft.invoice.tax_amount)*100))}}</p>
                <h3>Total due {{money(Math.round(Number(draft.invoice.amount)*100)+(noCharge?0:Math.round(Number(draft.invoice.tax_amount)*100)) )}}</h3>
                <p>{{noCharge?'This record will appear in the customer portal without requesting payment.':'This publishes the Stripe link in the portal and triggers a customer notification.'}}</p>
                <div class="row">
                  <button class="btn secondary small" @click="review.close()">Back to editing</button>
                  <button class="btn small" :disabled="draft.invoice.processing || changed || stale" @click="approveInvoice">{{noCharge?'Confirm no-charge record':'Approve payment request'}}</button>
                </div>
              </dialog>
              <div v-if="recorded.length" data-testid="warranty-invoices">
                <div v-for="item in recorded" :key="item.id" class="entry">
                  <div class="row"><strong>{{item.label}}</strong><strong>$0.00 due</strong></div>
                  <small v-if="item.estimate_id">Estimate #{{item.estimate_id}}</small>
                  <small>{{reference('NC',item.id)}} · Recorded {{date(item.recorded_at)}}</small>
                  <ServiceBreakdown :lines="item.lines" :invoice="item" title="Covered services" />
                  <a :href="'/work/invoices/covered/'+item.id+'/print'" target="_blank" rel="noopener">Print invoice ↗</a>
                </div>
              </div>
              <p v-if="!invoices.length && !recorded.length">No invoices yet.</p>
              <p v-else-if="isAdmin && outstanding">Verify receipt in Stripe before marking an invoice paid.</p>
              <div v-for="message in settlement.errors" role="alert">{{ message }}</div>
              <div v-for="invoice in invoices" :key="invoice.id" class="entry">
                <div class="row"><strong>{{ invoice.label }}</strong><strong>{{ money(invoice.amount_cents) }}</strong></div>
                <small>{{reference('INV',invoice.id)}} · <a :href="'/work/invoices/issued/'+invoice.id+'/print'" target="_blank" rel="noopener">Print invoice ↗</a></small>
                <small v-if="invoice.estimate_id">Estimate #{{invoice.estimate_id}}</small>
                <ServiceBreakdown :lines="invoice.lines" :invoice="invoice" />
                <small v-if="invoice.tax_cents != null">Subtotal {{money(invoice.amount_cents-invoice.tax_cents)}} · Sales tax {{money(invoice.tax_cents)}} · {{invoice.tax_jurisdiction}}</small>
                <small v-else-if="isAdmin">Legacy invoice · tax breakdown unavailable</small>
                <small v-if="invoice.paid_at">Paid · {{ date(invoice.paid_at) }}</small>
                <div class="row">
                  <a :href="invoice.invoice_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1">
                    {{ invoice.paid_at || isAdmin ? 'View invoice' : 'Pay invoice' }}<ArrowUpRight :size="16" />
                  </a>
                  <button v-if="isAdmin && !invoice.paid_at" class="btn small secondary" :disabled="settlement.processing"
                          @click="settlement.post('/work/payments/' + invoice.id + '/paid', { preserveScroll: true })">Mark paid</button>
                </div>
              </div>
            </section>
          </div>
        </template>
      </section>
    </template>
  </main>
</template>

<style scoped>
dialog{margin:auto;width:min(92vw,510px);padding:24px;border:1px solid var(--line);border-radius:18px;background:var(--paper);color:var(--text);overflow-wrap:anywhere}
dialog::backdrop{background:#071c2cb0}
dialog p{margin:.75rem 0}
.customer-picker{display:flex;align-items:end;flex-wrap:wrap;gap:.75rem;max-width:100%}
.customer-picker select{max-width:100%}
.project-picker{margin-bottom:1rem}
.project-picker form{align-items:end;margin-top:1rem}
.project-picker select{max-width:100%}
main{overflow-wrap:anywhere}
h1{font-size:clamp(2rem,5vw,3rem);margin:10px 0}
h2{display:flex;align-items:center;gap:10px;font-size:1.55rem;margin:0}
h2 svg,h3 svg,.empty svg{color:var(--sea)}
h3{margin:8px 0 16px}
.row,.overview{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;width:100%}
.picker{max-width:100%;width:360px;font-size:14px}
.layout,.pair{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:28px;align-items:start;margin-top:28px}
.pair{gap:14px;margin:0;align-items:end}
.single{grid-template-columns:1fr}
.single section{max-width:800px}
.overview,.placeholder,.empty,[role=status]{background:var(--wash);padding:20px;border-radius:14px;margin:18px 0}
.overview h3,.row h3{margin:6px 0}
.overview strong{font-size:1.1rem}
.overview small{margin-bottom:6px}
.badge{display:inline-block;font-size:13px;font-weight:750;text-transform:capitalize;color:var(--sea)}
.empty{text-align:center;padding:56px 18px}
.empty svg{margin:0 auto 16px}
.empty h2{justify-content:center}
.projects{margin-top:32px;padding-top:28px;border-top:1px solid var(--line)}
.entry{padding:16px 0;border-bottom:1px solid var(--line)}
.entry .row+.row,.entry small+.row{margin-top:8px}
.saved-drafts{background:var(--wash);border-radius:12px;padding:16px;margin-bottom:14px}
.saved-drafts .entry:last-child{border:0;padding-bottom:0}
.saved-drafts details{max-width:100%;min-width:0}
.draft-tools{display:grid;gap:8px;justify-items:start;padding-bottom:14px;border-bottom:1px solid var(--line)}
.copy{white-space:pre-wrap;margin:6px 0 12px}
article{margin-top:18px}
form{grid-template-columns:minmax(0,1fr)}
label,input,select,textarea{min-width:0;max-width:100%}
input[readonly]{background:var(--wash);color:var(--ink);font-weight:750}
button:disabled{opacity:.55;cursor:wait}
[role=status]{display:flex;align-items:center;gap:8px;color:var(--sea);font-weight:700}
@media(max-width:900px){.layout{grid-template-columns:minmax(0,1fr)}.picker{width:100%}}
@media(max-width:550px){.pair{grid-template-columns:minmax(0,1fr)}.overview{display:grid;gap:16px}.projects{padding-top:18px}}
</style>
