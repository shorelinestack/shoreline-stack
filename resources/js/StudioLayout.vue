<script setup>
import {computed, ref, watch} from 'vue'
import {Link, usePage} from '@inertiajs/vue3'
import {BookOpen, LayoutDashboard, Inbox, Users, FileText, BriefcaseBusiness, ReceiptText, CreditCard, Settings, UserRound, ExternalLink, LogOut, PanelLeft, Bell, Menu, X} from 'lucide-vue-next'
import logo from './mark.svg?raw'

const page = usePage()
const account = computed(() => page.props.studio ?? page.props.customerNav)
const groups = computed(() => page.props.customerNav ? [
  [['My profile','/profile',UserRound],['My requests','/requests',Inbox]],
  [['Estimates','/work?view=estimates',FileText],['Projects','/work?view=projects',BriefcaseBusiness],['Invoices','/work?view=invoices',ReceiptText]],
  [['New request','/requests/create',BookOpen]],
] : [
  [['Dashboard','/admin',LayoutDashboard],['Inquiries','/admin?view=inquiries',Inbox],['Customers','/admin?view=customers',Users]],
  [['Service catalog','/admin/catalog',BookOpen],['Estimates','/admin/estimates',FileText],['Projects','/admin/projects',BriefcaseBusiness],['Invoices','/admin/invoices',ReceiptText],['Payments','/admin/payments',CreditCard]],
  [['Settings','/admin/settings',Settings],['My profile','/profile',UserRound]],
])
const active = computed(()=>{
  const url = new URL(page.url, location.origin)
  if (page.props.customerNav && url.pathname === '/work') {
    return '/work?view=' + (url.searchParams.get('view') || 'projects')
  }
  for (const section of ['inquiries','customers']) {
    if(url.pathname.startsWith('/admin/'+section+'/')) return '/admin?view='+section
  }
  if(url.pathname.startsWith('/work/projects/')) return '/admin/projects'
  if(url.pathname==='/work/estimates/create') return '/admin/estimates'
  if(url.pathname==='/work') return url.searchParams.has('inquiry')?'/admin/estimates':'/admin/projects'
  if(url.pathname==='/admin' && url.searchParams.has('view')) return '/admin?view='+url.searchParams.get('view')
  return url.pathname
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
    <div class="content" :inert="drawer || undefined">
      <div class="bar">
        <button class="desktop" :aria-label="compact?'Expand sidebar':'Collapse sidebar'" @click="toggle"><PanelLeft :size="20"/></button>
        <button class="mobile" aria-label="Open menu" aria-controls="studio-sidebar" @click="drawer=true"><Menu :size="22"/></button>
        <span>{{ page.props.studio ? 'Administration' : 'My account' }}</span>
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
aside{display:flex;flex-direction:column;background:#102047;color:white;position:sticky;top:0;height:100dvh;overflow:auto;padding:0 14px;z-index:20}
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
.bar>span+.account{margin-left:auto}.account{color:var(--ink);border-left:1px solid var(--line);padding-left:16px}.account span{max-width:18ch;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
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
