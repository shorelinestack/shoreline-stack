<script setup>
import RecordTable from './RecordTable.vue'
import {ref} from 'vue'
import {Head,Link,router,useForm} from '@inertiajs/vue3'
import {ArrowUpRight, LoaderCircle} from 'lucide-vue-next'
const props=defineProps(['accessMode','accessOverride','accessNotice','section','records','filters','security','simulatedMail','notice','credits'])
const access=useForm({access_mode:props.accessMode,current_password:''})
const policy=useForm({require_email:!!props.security?.require_email,require_totp:!!props.security?.require_totp,current_password:''})
const title=props.section[0].toUpperCase()+props.section.slice(1)
const path='/admin/'+props.section
const search=ref(props.filters?.q ?? '')
const open=ref(props.filters?.changes==='1'?'changes':props.filters?.awaiting==='1'?'accepted':props.filters?.open==='1')
const appearance=window.shorelineAppearance
const money=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'})
const dateLabel={payments:'Paid', invoices:'Issued',projects:'Target',estimates:'Target'}
const filter=()=>router.get(path,{q:search.value||undefined,drafts:props.filters?.drafts?1:undefined,changes:open.value==='changes'?1:undefined,awaiting:open.value==='accepted'?1:undefined,open:open.value===true?'1':undefined})
function recordRow(r) {
  let href='/work?customer='+r.user_id+'&project='+r.project_id
  let note='#'+r.id+(r.current_version?' · v'+r.current_version:'')
  if(props.section==='estimates') href=r.status==='draft'?'/work/estimates/create?draft='+r.id:'/work/estimates/'+r.id
  else if(props.section!=='projects'){
    const ref='SS-'+(r.status==='no_charge'?'NC':'INV')+'-'+String(r.id).padStart(6,'0')
    href+='&tab=invoices'+(r.status==='draft'?'&draft='+r.id:'&detail='+ref)
    if(props.section==='payments') href+='&from=payments'
    note=(r.status==='draft'?'Draft #'+r.id:ref)+' · '+r.label
    if(r.estimate_id) note+=' · Estimate #'+r.estimate_id
    if(Number(r.warranty_cents)||Number(r.credit_cents)) note+=' · Service value '+money.format(r.gross_cents/100)+' · Covered '+money.format((Number(r.warranty_cents)+Number(r.credit_cents))/100)
  }
  if(props.section==='estimates' && r.pending_version) {
    if(r.status==='draft') note='Estimate #'+r.estimate_id
    note+=' · Draft v'+r.pending_version
  }
  return {href,note,cells:[r.title,r.name,r.status==='needs_revision'?'Changes requested':r.status.replaceAll('_',' '),r.date?.slice(0,10)||'—',r.amount_cents==null?'—':money.format(r.amount_cents/100)]}
}
</script>
<template>
  <Head :title="title+' | Shoreline Stack'"/>
  <main class="wrap py-10">
    <h1>{{title}}</h1>
    <a v-if="section==='invoices'" href="/admin/invoice-tax.csv" download>Download tax review CSV · payment requests</a>
    <template v-if="section==='settings'">
    <Link href="/admin/webhooks" class="btn secondary small">Webhook inbox →</Link>
    <form class="security" @submit.prevent="!access.processing && access.put('/admin/settings/access',{preserveScroll:true,onFinish:()=>access.reset('current_password')})">
      <h2>Customer access</h2>
      <p>Visitors can always submit inquiries. Staff can sign in at <strong>/admin/login</strong>.</p>
      <label>Portal access
        <select v-model="access.access_mode" :disabled="accessOverride || access.processing">
          <option value="open">Open</option>
          <option value="existing">Existing customers only</option>
          <option value="inquiry">Inquiry only</option>
        </select>
      </label>
      <small v-if="access.access_mode==='open'">Customers can register and sign in.</small>
      <small v-else-if="access.access_mode==='existing'">Existing customers can sign in and reset passwords. Registration is closed.</small>
      <small v-else>Registration, sign-in and password resets are paused. Customers are signed out on their next visit.</small>
      <p v-if="accessOverride" class="warning">The server has forced inquiry-only mode. Clear INQUIRY_ONLY and refresh configuration to restore admin control.</p>
      <template v-else>
        <label>Admin password for access changes<input type="password" v-model="access.current_password" autocomplete="current-password" required></label>
        <div role="alert" v-for="error in access.errors">{{error}}</div>
        <button class="btn small" :disabled="access.processing || access.access_mode===accessMode">{{access.processing?'Saving…':'Save customer access'}}</button>
        <strong role="status" v-if="access.recentlySuccessful">{{accessNotice}}</strong>
      </template>
    </form>
    <form class="security" @submit.prevent="!policy.processing && policy.put('/admin/settings/security',{preserveScroll:true,onFinish:()=>{ policy.current_password='' }})">
      <h2>Customer security</h2>
      <p>These requirements apply to all customers, including those already signed in. Administrator access is unchanged.</p>
      <label><input type="checkbox" :disabled="policy.processing" v-model="policy.require_email"> Require email verification</label>
      <small>Customers must open a verification link before accessing their account.</small>
      <p v-if="simulatedMail" class="warning">Email delivery is simulated here. Unverified customers cannot receive a link. Keep this off for normal preview use.</p>
      <label><input type="checkbox" :disabled="policy.processing" v-model="policy.require_totp"> Require two-step verification</label>
      <small>Customers pair an authenticator app and receive recovery codes. Turning this off pauses the requirement and retains existing pairings.</small>
      <label>Confirm your admin password<input type="password" v-model="policy.current_password" autocomplete="current-password" required></label>
      <div role="alert" v-for="error in policy.errors">{{error}}</div>
      <button class="btn small" :disabled="policy.processing">
        <LoaderCircle v-if="policy.processing" :size="16" class="motion-safe:animate-spin" aria-hidden="true"/>
        {{ policy.processing ? 'Saving…' : 'Save security settings' }}
      </button>
      <strong role="status">{{ policy.processing ? 'Saving your security settings…' : policy.hasErrors ? '' : notice }}</strong>
    </form>
    <div class="panel">
      <h2>Appearance</h2>
      <label>Color mode
        <select id="appearance" :value="appearance.mode" @change="appearance.select($event.target.value)">
          <option value="system">Auto</option><option value="light">Light</option><option value="dark">Dark</option>
        </select>
      </label>
      <p>Auto follows this device’s color preference.</p>
      <Link href="/profile">Edit profile and password →</Link>
    </div>
    </template>
    <template v-else>
      <form @submit.prevent="filter" class="flex flex-wrap items-center gap-3">
        <input type="search" v-model="search" aria-label="Search records" placeholder="Customer or project" maxlength="100">
        <Link v-if="section==='estimates'" :href="filters.drafts ? path : path+'?drafts=1'">{{filters.drafts?'Sent estimates':'Saved drafts'}}</Link>
        <Link v-if="section==='invoices'"  :href="filters.drafts ? path : path+'?drafts=1'">{{filters.drafts?'Issued invoices':'Saved drafts'}}</Link>
        <select v-if="section!=='payments' && !filters.drafts" aria-label="Status" v-model="open" @change="filter">
          <option :value="false">All statuses</option>
          <option v-if="section==='estimates'" value="changes">Changes requested</option>
          <option v-if="section==='estimates'" value="accepted">Accepted — Awaiting conversion</option>
          <option :value="true">{{ {estimates:'Pending',projects:'Active',invoices:'Unpaid'}[section] }}</option>
        </select>
        <button class="btn small">Search</button>
        <Link v-if="section==='projects'" href="/work/projects/create" class="ml-auto">New project →</Link>
        <Link v-else-if="section==='estimates'" href="/work/estimates/create" class="ml-auto">Add estimate →</Link>
        <Link v-else href="/work" class="ml-auto">Open workspace →</Link>
      </form>
      <p v-if="filters.drafts">Private drafts · Amounts are before tax. Select a draft to review it.</p>
      <div v-if="credits" class="panel">
        <strong>Value covered · {{ money.format((Number(credits.warranty)+Number(credits.other))/100) }}</strong>
        <small>Warranty {{money.format(credits.warranty/100)}} · Other credits {{money.format(credits.other/100)}} · Across matching invoices</small>
      </div>
      <div class="panel">
        <RecordTable v-if="records.data.length" :title="title" :columns="[title.slice(0,-1),'Customer','Status',filters.drafts?'Updated':dateLabel[section],section==='projects'?'Approved':'Total']" :rows="records.data.map(recordRow)" />
        <p v-if="!records.data.length">No {{section}} {{search || open ? 'match this filter.' : 'yet.'}} <Link v-if="search || open" :href="path">Clear filters</Link></p>
      </div>
      <div class="flex gap-4 mt-4">
        <Link v-if="records.prev_page_url" :href="records.prev_page_url">← Previous</Link>
        <Link v-if="records.next_page_url" :href="records.next_page_url">Next →</Link>
      </div>
    </template>
  </main>
</template>
<style scoped>
.security{display:grid;gap:12px}
.security h2,.security p{margin:0}
.security input[type=checkbox]{display:inline-block;width:18px;height:18px;vertical-align:middle;margin:0 6px 0 0;accent-color:var(--sea)}
.security button{justify-self:start}
.security .warning{color:var(--alert);font-size:14px}
h1{font-size:clamp(2rem,5vw,3rem)}
.panel,form{background:var(--paper);padding:20px;border:1px solid var(--line);border-radius:14px;margin-top:18px}
form{display:flex;max-width:none}form :is(input,select){width:auto;max-width:100%;margin:0}
.line{display:grid;align-items:center;gap:16px;grid-template-columns:2fr 1fr 1fr auto auto;padding:16px 0;overflow-wrap:anywhere}
.line+.line{border-top:1px solid var(--line)}.line small{display:block;color:var(--text)}
@media(max-width:740px){.line{grid-template-columns:1fr auto}.line svg{display:none}}
</style>
