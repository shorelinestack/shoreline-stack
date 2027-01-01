<script setup>
import PreviewTabs from './PreviewTabs.vue'
import { ref,computed } from 'vue'
import { Head,Link } from '@inertiajs/vue3'
import { CalendarDays,ArrowRight,Globe2,ShieldCheck,Tags,Handshake,Award,CodeXml,PanelsTopLeft,Wrench,Workflow,Server,MessagesSquare,Menu,X,Check,GitBranch } from 'lucide-vue-next'
import { services,technology,steps,faq,plans,projects,testimonials } from './en'
import Forms from './Forms.vue'
import DemoButton from './DemoButton.vue'
import logo from './mark.svg?raw'
const props=defineProps(['existingOnly','inquiryOnly','appVersion','emailAvailable','section','projectSlug','member','received','requests','reference'])
const usd=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD',maximumFractionDigits:0})
const project=computed(()=>projects.find(item=>item.slug===props.projectSlug))
const menu=ref(false)
const preview=ref(null)
const selectedProject=ref(null)
function enlarge(project) {
  selectedProject.value=project
  preview.value.showModal()
}
const appearance=window.shorelineAppearance
const nav={home:'Home',services:'Services',technologies:'Technologies',pricing:'Pricing',portfolio:'Portfolio',about:'About',contact:'Contact'}
const titles={...nav,portal:'Client Portal',faq:'FAQs',process:'How it works',login:'Sign in',signup:'Sign up',inbox:'Studio inbox',requests:'Your requests',privacy:'Privacy'}
const highlights=[[Award,'20+ years','of experience'],[Tags,'From $25','for small fixes'],[CalendarDays,'Free consultation','30-minute video call'],[ShieldCheck,'90-day warranty','on development'],[Globe2,'Worldwide','based in New Jersey'],[Handshake,'Month to month','no long contracts']]
const icons=[CodeXml,PanelsTopLeft,Wrench,Workflow,Server,MessagesSquare]
const home=computed(()=>props.section==='home')
const show=id=>home.value||props.section===id
const tenure=ref(1)
const rate=computed(()=>tenure.value>=6?.8:tenure.value>=3?.9:1)
const book='/contact?type=consultation'
const quote=name=>'/contact?service='+encodeURIComponent(name)

</script>
<template>
<Head :title="(project?.title ?? titles[section])+' | Shoreline Stack'"/>
<header><div class="wrap flex items-center justify-between">
<a class="brand" href="/"><span v-html="logo"></span>Shoreline<span>Stack</span></a>
<nav :class="{open:menu}" @click="menu=false"><Link v-for="(label,key) in nav" :href="key==='home'?'/':'/'+key" :aria-current="(section===key || (project && key==='portfolio'))?'page':undefined">{{label}}</Link></nav>
<div class="flex items-center gap-3">
<PreviewTabs/>
<select id="appearance" aria-label="Color mode" :value="appearance.mode" @change="appearance.select($event.target.value)"><option value="system">Auto</option><option value="light">Light</option><option value="dark">Dark</option></select>
<Link v-if="inquiryOnly && !member" class="btn small" href="/portal">Client Portal</Link>
<Link v-else-if="existingOnly && !member" class="btn small" href="/login">Sign in</Link>
<Link v-else class="btn small" :href="member?'/profile':'/signup'">{{member?'Account':'Sign up'}} <ArrowRight :size="16"/></Link>
<button class="toggle" aria-label="Navigation" :aria-expanded="menu" @click="menu=!menu"><X v-if="menu"/><Menu v-else/></button>
</div></div></header>
<main>
  <dialog ref="preview" class="project-preview" aria-labelledby="preview-title" @click.self="preview.close()">
    <div v-if="selectedProject">
      <div class="flex items-center justify-between gap-4 mb-3">
        <strong id="preview-title">{{selectedProject.title}}</strong>
        <button autofocus @click="preview.close()" aria-label="Close preview"><X/></button>
      </div>
      <img :src="'/project-previews/'+selectedProject.slug+'.jpg'" :alt="selectedProject.title + ' screenshot'">
    </div>
  </dialog>
<template v-if="project">
  <section class="hero">
    <div class="wrap case-intro">
      <div>
        <Link href="/portfolio">← All projects</Link>
        <h1>{{project.title}}</h1>
        <p>{{project.summary}}</p>
        <div class="flex flex-wrap items-center gap-5 mt-6">
          <DemoButton :project="project" @preview="enlarge(project)" />
          <a :href="project.repo">View source</a>
          <a :href="project.download" download>Download ZIP</a>
        </div>
      </div>
      <button class="project-shot" :aria-label="'Preview '+project.title" @click="enlarge(project)">
        <img :src="'/project-previews/'+project.slug+'.jpg'" width="1280" height="800" :alt="project.title+' screenshot'">
        <span>Enlarge</span>
      </button>
    </div>
  </section>
  <section class="wrap block case-body">
    <div>
      <div class="kicker">What we built</div>
      <h2>{{project.headline}}</h2>
      <div class="case-story">
        <p>{{project.story}}</p>
        <p v-if="project.followUp" class="mt-4">{{project.followUp}}</p>
      </div>
      <h2>Technology &amp; features used in this project</h2>
      <dl>
        <div v-for="[category,name,detail] in project.features" :key="category">
          <dt>{{category}}</dt>
          <dd><strong>{{name}}</strong><p>{{detail}}</p></dd>
        </div>
      </dl>
    </div>
    <aside>
      <div class="kicker">Project walkthrough</div>
      <h3>What to try</h3>
      <ol><li v-for="step in (inquiryOnly && project.slug==='shoreline-stack' ? project.walkthrough.slice(0,2) : project.walkthrough)" :key="step">{{step}}</li></ol>
    </aside>
  </section>
  <section v-if="project.startingPrice" class="case-budget">
    <div class="wrap block case-body">
      <div>
        <div class="kicker">{{project.packageLabel}}</div>
        <h2>Starting at <strong>{{usd.format(project.startingPrice)}}</strong></h2>
        <p>{{project.basePackage}}</p>
        <Link class="btn mt-5" :href="quote(project.title+' • Similar project')">Request your free estimate <ArrowRight :size="18"/></Link>
      </div>
      <p>{{project.pricingNote}}</p>
    </div>
  </section>
</template>
<template v-if="home">
<section class="hero"><div class="wrap hero-inner">
<div><div class="eyebrow"><i></i> Independent software studio</div>
<h1>Your Dreams.<br><em>Our Solutions.</em></h1>
<p>Custom software, automation and technical support for individuals and businesses. Work directly with a developer who brings 20+ years of experience to your project.</p>
<div class="actions"><Link class="btn" :href="book"><CalendarDays :size="19"/>Free consultation</Link><Link class="btn secondary" href="/services">Explore services <ArrowRight :size="18"/></Link></div></div>
<div class="art" aria-hidden="true">
<svg class="waves" viewBox="0 0 670 440"><path v-for="n in 16" :d="'M0 '+(310+n*7)+' C180 '+(130+n*12)+' 390 '+(580-n*6)+' 670 '+(179+n*9)" fill="none" stroke="currentColor" opacity=".18"/></svg>
<div class="editor"><div class="editorbar"><i></i><i></i><i></i><span>workflow.js</span></div>
<div class="code"><div><b>import</b> { automate } <b>from</b> <u>'./tools'</u></div><div>&nbsp;</div>
<div><b>const</b> <strong>launch</strong> = <b>async</b> () => {</div>
<div>　<b>await</b> <strong>automate</strong>({</div>
<div>　　project: <u>'Shoreline'</u>,</div>
<div>　　status: <u>'ready'</u></div>
<div>　})</div><div>}</div></div>
<div class="editorfoot"><GitBranch/> main <span>JavaScript</span></div></div>
<div class="tile"><CodeXml/></div>
<div class="chart"><div class="flex items-center gap-2"><span class="dot"></span> System activity</div>
<svg viewBox="0 0 180 65"><defs><linearGradient id="area" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".28"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs><path d="M1 54 25 40 46 46 73 22 92 32 111 24 134 30 157 9 177 5V65H1Z" fill="url(#area)"/><path d="M1 54 25 40 46 46 73 22 92 32 111 24 134 30 157 9 177 5" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/></svg></div>
<div class="deployed"><Check/> Build successful</div>
</div></div></section>
<div class="highlights"><div class="wrap"><div v-for="[Icon,title,sub] in highlights"><component :is="Icon"/><strong>{{title}}</strong><small>{{sub}}</small></div></div></div>
</template>
<section v-if="show('services')" class="wrap block">
<div class="kicker">Our services</div><div class="heading"><h2>How we can help</h2><Link v-if="home" href="/services">All services →</Link></div>
<div class="cards"><article v-for="([name,text,detail],i) in services"><component :is="icons[i]"/><h3>{{name}}</h3><p>{{text}}</p><p v-if="!home">{{detail}}</p><Link :href="quote(name)">Request a quote →</Link></article></div></section>
<section class="tinted" v-if="show('technologies')"><div class="wrap block"><div class="kicker">Technologies</div><h2>Working with your existing tools</h2>
<template v-if="home"><div class="chips"><span v-for="t in ['Laravel','Vue.js','Python','C# / .NET','WordPress','Java','React','MySQL']">{{t}}</span></div><Link href="/technologies">Explore all technologies →</Link></template>
<div v-else class="cards"><article v-for="[title,text] in technology"><h3>{{title}}</h3><p>{{text}}</p></article></div></div></section>
<section class="wrap block" v-if="show('process')"><div class="kicker">How it works</div><h2>From first call to handoff</h2><div class="cards four"><article v-for="([title,text],i) in steps"><em>0{{i+1}}</em><h3>{{title}}</h3><p>{{text}}</p></article></div><Link v-if="home" href="/process">Review the process →</Link><p v-else>Bring a sample, screenshot or short description to the call. We’ll decide together how to verify the result and what documentation you need.</p></section>
<section class="wrap block" v-if="show('portfolio')">
  <div class="kicker">Portfolio</div>
  <div class="heading"><h2>{{home?'Featured work':'Studio projects'}}</h2><Link v-if="home" href="/portfolio">All projects →</Link></div>
  <div class="project-grid">
    <article v-for="project in projects" :key="project.title">
      <div class="project-shot">
        <Link :href="'/portfolio/'+project.slug" :aria-label="'Explore '+project.title">
          <img loading="lazy" :src="'/project-previews/'+project.slug+'.jpg'" width="1280" height="800" alt="">
        </Link>
        <button :aria-label="'Preview '+project.title" @click="enlarge(project)">Enlarge</button>
      </div>
      <small>{{project.url?'Available now':'Preview available'}}</small>
      <h3><Link :href="'/portfolio/'+project.slug">{{project.title}}</Link></h3><strong>{{project.stack}}</strong>
      <p>{{project.description}}</p>
      <div class="flex flex-wrap items-center gap-4 mt-auto">
        <DemoButton :project="project" @preview="enlarge(project)" />
        <Link :href="'/portfolio/'+project.slug">Project details →</Link>
        <a v-if="project.repo" :href="project.repo">View source</a>
        <a v-if="project.download" :href="project.download" download>Download ZIP</a>
        <Link :href="quote(project.title+' • Similar project')">Request something similar →</Link>
      </div>
    </article>
  </div>
</section>
<section class="tinted" v-if="show('pricing')"><div class="wrap block"><div class="kicker">Pricing in USD</div><h2>Choose how you pay</h2>
<div class="cards"><article v-for="[name,price,desc] in [['Small fixes','From $25','A focused repair or troubleshooting session.'],['Fixed projects','By quote','Agree on a price and scope before development starts.'],['Hourly work','$50 / hour','Flexible help when the scope may change.']]"><h3>{{name}}</h3><em>{{price}}</em><p>{{desc}}</p><Link :href="quote(name)">Get an estimate →</Link></article></div>
<Link v-if="home" href="/pricing">See retainers and payment terms →</Link>
<template v-else><h2>Monthly development plans</h2>
<label>Preview loyalty pricing <select v-model.number="tenure"><option value="1">Months 1–2</option><option value="3">Months 3–5 · 10% off</option><option value="6">Month 6 onward · 20% off</option></select></label>
<div class="cards four"><article v-for="[name,hours,price] in plans"><h3>{{name}}</h3><em>${{(price*rate).toFixed(2)}}</em><p>{{hours}} hours per month</p><Link :href="quote(name+' plan')">Ask about {{name}} →</Link></article></div>
<p>Pause or cancel anytime. Earned discounts stay with you. Up to half your plan hours can roll forward one month only and are used first. Each month, the first 10 additional hours cost $25 each, then $50 per hour. Custom plans are available.</p>
<h3>Website maintenance & hosting</h3><p>Basic maintenance starts at $15/month for updates, weekly backups and uptime monitoring. Standard at $30 adds daily backups, security scans and 30 minutes of edits. Premium at $60 includes performance tuning and one hour of minor updates. Hosting is quoted separately and includes domain management. Registration and renewal fees are separate.</p>
<h3>Payment terms</h3><p>{{faq[1][1]}} {{faq[6][1]}}</p></template></div></section>
<section v-if="show('about')" class="wrap block bio"><div class="kicker">Meet the founder</div><h2>Christopher Bittner</h2><strong>Founder & Lead Software Developer · New Jersey</strong>
<p>I started Shoreline Stack to help people achieve their dreams through fair, affordable software development. Whether you have one stubborn bug or an idea for a new business, you’ll work directly with me.</p>
<Link v-if="home" href="/about">More about Christopher →</Link><p v-else>Over 20 years, I’ve worked with startups, small businesses and enterprise teams across healthcare, finance, banking, retail and e-commerce. Today I work remotely with customers worldwide.</p></section>
<section class="wrap block" v-if="home&&testimonials.length"><h2>Customer stories</h2><blockquote v-for="item in testimonials">{{item.quote}} — {{item.name}}</blockquote></section>
<section v-if="show('faq')" class="wrap block bio"><h2>Frequently asked questions</h2><details v-for="[q,a] in faq.slice(0,home?4:faq.length)"><summary>{{q}}</summary><p>{{a}}</p></details><Link v-if="home" href="/faq">All questions →</Link></section>
<section v-if="section==='portal'" class="wrap block bio">
  <div class="kicker">Client Portal</div>
  <h1>Temporarily unavailable</h1>
  <p>We’re updating the portal. Sign-in and new accounts are paused while we finish the work.</p>
  <p>Need a quote or an update on your project? Send us an inquiry and we’ll reply by email. No account needed.</p>
  <Link class="btn" href="/contact">Submit an inquiry <ArrowRight :size="18"/></Link>
</section>
<Forms v-if="['login','signup','contact','requests','inbox'].includes(section)" :key="$page.url" v-bind="props"/>
<section class="wrap block bio" v-if="section==='privacy'"><h2>Privacy</h2><p>We store account and contact details, inquiries, estimates, project updates and invoice records to manage your work. We use your email for account and project notifications. Hosted invoices open on Stripe, where you enter your payment details.</p><p>Session cookies keep you signed in and your browser stores your color preference. Please omit passwords, health information and sensitive customer data from requests.</p><Link href="/contact">Ask about your data →</Link></section>
<section class="call" v-if="!project && !['portal','login','signup','contact','requests','inbox'].includes(section)"><h2>What would you like to build?</h2><Link class="btn" :href="book">Request a free consultation <ArrowRight/></Link></section>
</main>
<footer><div class="wrap flex flex-wrap gap-5 items-center"><strong>© {{new Date().getFullYear()}} Shoreline Stack</strong><a href="mailto:contact@shorelinestack.com">contact@shorelinestack.com</a><Link href="/faq">FAQ</Link><Link href="/privacy">Privacy</Link><Link v-if="inquiryOnly && !member" href="/portal">Client Portal</Link><Link v-else :href="member?'/profile':'/login'">{{member?'Account':'Sign in'}}</Link><a href="/status">Status · v{{ appVersion }}</a></div></footer>
</template>

