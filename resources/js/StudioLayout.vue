<script setup>
import PreviewTabs from './PreviewTabs.vue'
import {computed, ref, watch} from 'vue'
import {Link, usePage} from '@inertiajs/vue3'
import {BookOpen, LayoutDashboard, Inbox, Users, FileText, BriefcaseBusiness, ReceiptText, CreditCard, Settings, UserRound, ExternalLink, LogOut, PanelLeft, Bell, Menu, X} from 'lucide-vue-next'
import logo from './mark.svg?raw'

const page = usePage()
const account = computed(() => page.props.studio ?? page.props.customerNav)
const groups = computed(() => page.props.customerNav ? [
  [['Dashboard','/work?view=dashboard',LayoutDashboard],['My requests','/requests',Inbox]],
  [['Projects','/work?view=projects',BriefcaseBusiness],['Estimates','/work?view=estimates',FileText],['Invoices','/work?view=invoices',ReceiptText],['Payments','/work?view=payments',CreditCard]],
  [['New request','/requests/create',BookOpen],['My profile','/profile',UserRound]],
] : [
  [['Dashboard','/admin',LayoutDashboard],['Inquiries','/admin?view=inquiries',Inbox],['Customers','/admin?view=customers',Users]],
  [['Projects','/admin/projects',BriefcaseBusiness],['Estimates','/admin/estimates',FileText],['Invoices','/admin/invoices',ReceiptText],['Payments','/admin/payments',CreditCard]],
  [['Service catalog','/admin/catalog',BookOpen],['Settings','/admin/settings',Settings],['My profile','/profile',UserRound]],
])
const active = computed(()=>{
  const url = new URL(page.url, location.origin)
  const q=url.searchParams
  if(url.pathname==='/work' && q.get('from')==='payments') return page.props.customerNav?'/work?view=payments':'/admin/payments'
  if (page.props.customerNav && url.pathname === '/work') {
    if(q.has('within')) return '/work?view=projects'
    return '/work?view=' + (url.searchParams.get('view') || 'projects')
  }
  for (const section of ['inquiries','customers']) {
    if(url.pathname.startsWith('/admin/'+section+'/')) return '/admin?view='+section
  }
  if(url.pathname.startsWith('/work/projects/')) return '/admin/projects'
  if(url.pathname.startsWith('/work/estimates/')) return page.props.customerNav?'/work?view=estimates':'/admin/estimates'
  if(url.pathname==='/work') return q.has('draft')?'/admin/invoices':q.has('detail') && q.get('tab')==='estimates'?'/admin/estimates':q.has('detail')?'/admin/invoices':'/admin/projects'
  if(url.pathname==='/admin' && url.searchParams.has('view')) return '/admin?view='+url.searchParams.get('view')
  return url.pathname
})
const trail=computed(()=>{
  const {pathname,searchParams:q}=new URL(page.url,location.origin)
  const section=groups.value.flat().find(([,href])=>href===active.value)
  if(!section) return null
  let current
  if(pathname==='/work') {
    const ref=q.get('detail')
    if(ref) current=ref.replace(/^estimate-/,'Estimate #')
    else if(q.has('draft')) current='Draft #'+q.get('draft')
    else if(q.has('project')) current=page.props.projects?.[0]?.title
  } else if(pathname.startsWith('/admin/inquiries/')) current='INQ-'+String(page.props.inquiry.id).padStart(5,'0')
  else if(pathname.startsWith('/admin/customers/')) current=page.props.customer.name
  else if(page.props.offer) current='Estimate #'+page.props.offer.id
  else if(page.props.savedDraft) current='Edit draft'
  else if(pathname.startsWith('/work/')) current=page.props.mode==='link'?'Link project':page.props.revision?'Revise estimate':'Create'
  else if(pathname==='/requests' && q.has('id')) current='INQ-'+q.get('id').padStart(5,'0')
  return current?{label:section[0],href:section[1],current}:null
})
const compact=ref(false), drawer=ref(false), alerts=ref(false)
try { compact.value=localStorage.getItem('studio.compact')==='yes' } catch {}
function toggle(){
  compact.value=!compact.value
  try { localStorage.setItem('studio.compact',compact.value?'yes':'no') } catch {}
}
function close(){drawer.value=false;alerts.value=false}
watch(()=>page.url,close)
</script>

<template>
  <slot v-if="!account"/>
  <div v-else class="studio" :class="{compact,drawer}" @keydown.esc="close">
    <button v-if="drawer" class="shade" aria-label="Close navigation" @click="close"/>
    <aside id="studio-sidebar" :aria-label="page.props.studio ? 'Administration menu' : 'Customer menu'">
      <Link class="wordmark" :href="page.props.studio ? '/admin' : '/profile'" aria-label="Shoreline Stack" @click="close"><span v-html="logo"/><span class="caption">Shoreline <b>Stack</b></span></Link>
      <button class="mobile dismiss" aria-label="Close menu" @click="close"><X/></button>
      <div role="navigation" :aria-label="page.props.studio ? 'Studio' : 'Customer'">
        <div class="group-links" v-for="group in groups" :key="group[0][0]">
          <Link v-for="[label,path,icon] in group" :key="path" :href="path" :title="label" :aria-label="label"
            :aria-current="active===path?'page':null" @click="close">
            <component :is="icon" :size="19"/><span class="caption">{{ label }}</span>
            <span v-if="label==='Inquiries' && page.props.studio.new" class="number caption">{{ page.props.studio.new }}</span>
          </Link>
        </div>
      </div>
      <div class="group-links bottom">
        <Link href="/" aria-label="View website" title="View website"><ExternalLink :size="19"/><span class="caption">View website</span></Link>
        <Link href="/logout" method="post" as="button" aria-label="Sign out" title="Sign out"><LogOut :size="19"/><span class="caption">Sign out</span></Link>
      </div>
    </aside>
    <PreviewTabs/>
    <div class="content" :inert="drawer || undefined">
      <div class="bar">
        <button class="desktop" :aria-label="compact?'Expand sidebar':'Collapse sidebar'" @click="toggle"><PanelLeft :size="20"/></button>
        <button class="mobile" aria-label="Open menu" aria-controls="studio-sidebar" @click="drawer=true"><Menu :size="22"/></button>
        <nav v-if="trail" aria-label="Breadcrumb" class="crumbs">
          <Link :href="trail.href" :aria-label="'Return to '+trail.label">{{trail.label}}</Link>
          <span aria-hidden="true">/</span><span aria-current="page">{{trail.current}}</span>
        </nav>
        <span v-else>{{ page.props.studio ? 'Administration' : 'My account' }}</span>
        <button v-if="page.props.studio" class="bell" aria-label="Notifications" :aria-expanded="alerts" @click="alerts=!alerts"><Bell :size="20"/><i v-if="page.props.studio.new"/></button>
        <Link class="account" href="/profile" aria-label="Account settings"><b>{{account.name.charAt(0).toUpperCase()}}</b><span>{{account.name}}</span></Link>
        <div class="notifications" v-if="page.props.studio && alerts">
          <strong>Notifications</strong>
          <Link href="/admin?view=inquiries&status=new" @click="close">{{page.props.studio.new}} new {{page.props.studio.new===1?'inquiry':'inquiries'}} →</Link>
        </div>
      </div>
      <div @click="alerts=false"><slot/></div>
    </div>
  </div>
</template>

<style scoped>
.studio{--rail:234px;display:grid;grid-template-columns:var(--rail) minmax(0,1fr);background:var(--wash);min-height:100vh}
aside{display:flex;flex-direction:column;background:#102047;color:white;position:sticky;top:0;height:calc(100dvh - var(--dev-height,0px));overflow:auto;padding:0 14px;z-index:20}
.wordmark,.group-links :is(a,button),.bar,.account{display:flex;align-items:center;gap:12px}
.wordmark{height:70px;flex:none;color:white;font-size:18px;letter-spacing:-.6px;padding-left:9px;gap:8px}
.wordmark b{color:#91beff}.wordmark :deep(svg){width:30px;height:30px}
.group-links{border-top:1px solid #ffffff20;padding:15px 0;display:grid;gap:4px}
.group-links :is(a,button){color:#d1dff8;padding:11px 14px;border-radius:9px;font-size:14px;font-weight:650}
.group-links :is(a,button):hover{background:#ffffff12;color:white}
.group-links [aria-current]{background:#265ddd;color:white}
.number{margin-left:auto;background:#ffffff24;padding:0 7px;border-radius:10px;font-size:12px}
.bottom{margin-top:auto}.bar{background:var(--paper);height:70px;border-bottom:1px solid var(--line);padding:0 4%;position:relative;color:var(--text);font-size:14px;font-weight:700}
.bar button{color:var(--text);padding:6px}.bell{margin-left:auto;position:relative}.bell i{position:absolute;background:var(--sea);border:2px solid var(--paper);border-radius:50%;width:11px;height:11px;right:4px;top:3px}
.crumbs{display:flex;gap:.6rem;align-items:center;min-width:0}
.crumbs a{color:var(--sea);white-space:nowrap}
.crumbs span:last-child{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.bar>nav+.account,.bar>span+.account{margin-left:auto}.account{color:var(--ink);border-left:1px solid var(--line);padding-left:16px}.account span{max-width:18ch;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.account b{display:grid;place-items:center;color:var(--sea);background:var(--sky);border-radius:50%;width:34px;height:34px}
.notifications{position:absolute;right:4%;top:62px;padding:18px;display:grid;gap:8px;background:var(--paper);border:1px solid var(--line);box-shadow:0 8px 24px #1321441a;z-index:10;border-radius:12px}
.content :deep(main.wrap){width:min(92%,1280px)}
.mobile,.shade{display:none}
@media(min-width:901px){
  .compact{--rail:78px}.compact .caption{display:none}.compact .group-links :is(a,button){justify-content:center}
}
@media(max-width:900px){
  .studio{display:block}.desktop,.account span{display:none}.mobile{display:block}
  aside{position:fixed;inset:0 auto 0 0;width:min(290px,90vw);display:none}
  .drawer aside{display:flex}.shade{display:block;position:fixed;inset:0;background:#08193585;z-index:19}
  .dismiss{position:absolute;top:23px;right:12px;color:white}.bar{gap:6px;height:60px}
}
</style>
