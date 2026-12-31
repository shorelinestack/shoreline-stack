<script setup>
import {useForm,Link,router} from '@inertiajs/vue3'
import {ref} from 'vue'
const props=defineProps(['section','emailAvailable','member','received','requests','reference'])
const params=new URLSearchParams(location.search)
const contact=props.section==='contact'
const signup=props.section==='signup'
const times=Array.from({length:28},(_,i)=>String(8+Math.floor(i/2)).padStart(2,'0')+(i%2?':30':':00'))
const day=ref(''),time=ref('10:00')
const form=useForm(contact?{
  name:'',email:'',message:params.get('service')?params.get('service')+' — ':'',
  type:['consultation','support'].includes(params.get('type'))?params.get('type'):'quote',
  platform:'Google Meet',website:''
}:{name:'',email:'',password:'',password_confirmation:''})
function send(){
  if(contact) form.transform(data=>({...data,preferred_at:day.value+'T'+time.value})).post('/requests')
  else form.post('/'+props.section,{onFinish:()=>form.reset('password','password_confirmation')})
}
const dateText=d=>new Date(d.replace(' ','T')+'Z').toLocaleString()
</script>
<template>
<section class="wrap block bio">
<template v-if="section==='inbox'">
<h2>Studio inbox</h2><Link href="/portal">Back to portal</Link>
<p v-if="!requests.length">No requests received yet.</p>
<article v-for="r in requests" :key="r.id" class="my-4">
<strong>#{{r.id}} · {{r.type}} · {{r.name}}</strong><small>{{dateText(r.created_at)}}</small>
<a :href="'mailto:'+r.email">{{r.email}}</a><p class="whitespace-pre-wrap">{{r.message}}</p>
<span v-if="r.platform">{{r.platform}} requested for {{dateText(r.preferred_at)}} local time</span>
</article>
</template>
<template v-else-if="section==='portal'">
<h2>Welcome, {{member.name}}</h2>
<small>Account #{{member.id}}</small>
<div class="actions">
<Link href="/work">Estimates, projects &amp; invoices →</Link>
<Link href="/profile">My profile</Link>
<Link v-if="member.is_admin" href="/admin">Administration →</Link>
</div>
<div class="actions"><Link class="btn" href="/contact">New request</Link><Link href="/contact?type=consultation">Request a call</Link><button @click="router.post('/logout')">Sign out</button></div>
<h3>Your requests</h3>
<p v-if="!requests.length">Requests you submit while signed in will appear here.</p>
<article v-for="r in requests" :key="r.id" class="my-4 break-words"><strong class="capitalize">INQ-{{String(r.id).padStart(5,"0")}} · {{r.type}} · {{r.status}}</strong><small>{{dateText(r.created_at)}}</small><p>{{r.message}}</p><p v-if="r.platform">Requested via {{r.platform}} for {{dateText(r.preferred_at)}} local time.</p></article>
</template>
<template v-else-if="received"><h2>Request received</h2><strong v-if="reference">Reference {{ reference }}</strong><p v-if="received==='consultation'">Your time is pending confirmation. Please wait for a reply before adding it to your calendar.</p><p v-else>Your project details have been saved for review.</p><Link :href="member?'/portal':'/'">{{member?'Review your requests':'Back to home'}} →</Link></template>
<template v-else>
<h2>{{contact?(form.type==='consultation'?'Free consultation':'Let’s talk about your project'):signup?'Create an account':'Sign in'}}</h2>
<p v-if="contact">Email <a href="mailto:contact@shorelinestack.com">contact@shorelinestack.com</a> or use this form. I aim to reply within 24 hours. You can request a quote or a call without an account.</p>
<p v-else-if="signup">Track your requests in one place. Already registered? <Link href="/login">Sign in</Link></p>
<p v-else>New here? <Link href="/signup">Create an account</Link></p>
<p v-if="signup && emailAvailable === false">You can sign in right away. Email verification and password resets are temporarily unavailable. Save your password somewhere safe.</p>
<form @submit.prevent="send" :autocomplete="contact?'off':undefined">
<label v-if="contact">How can I help?<select v-model="form.type"><option value="quote">Project quote</option><option value="consultation">Free 30-minute video call</option><option value="support">Technical support</option></select></label>
<label v-if="signup||contact">Name<input v-model="form.name" required maxlength="100" :autocomplete="contact?'off':'name'"></label>
<label>Email<input type="email" v-model="form.email" required :autocomplete="contact?'off':'email'"></label>
<template v-if="contact">
<input hidden tabindex="-1" autocomplete="off" v-model="form.website">
<template v-if="form.type==='consultation'">
<p>Request a time any day, 8 AM–10 PM Eastern. I’ll confirm availability by email.</p>
<label>Video platform<select v-model="form.platform"><option>Google Meet</option><option>Microsoft Teams</option><option>Zoom</option></select></label>
<div class="grid sm:grid-cols-2 gap-3"><label>Preferred date<input type="date" required v-model="day"></label><label>Start time (Eastern)<select v-model="time"><option v-for="t in times" :value="t">{{(+t.slice(0,2)%12||12)+t.slice(2)+(parseInt(t)>=12?' PM':' AM')}}</option></select></label></div>
</template>
<label>Project details<textarea rows="4" required maxlength="4000" v-model="form.message"></textarea></label>
<small>Leave out passwords and confidential customer data. <Link href="/privacy">Privacy</Link></small>
</template>
<template v-else><label>Password<input type="password" required :minlength="signup?12:1" :autocomplete="signup?'new-password':'current-password'" v-model="form.password"></label>
<label v-if="signup">Confirm password (12+ characters)<input type="password" required autocomplete="new-password" v-model="form.password_confirmation"></label></template>
<Link v-if="section==='login' && emailAvailable !== false" href="/forgot-password">Forgot your password?</Link>
<div role="alert" v-for="error in form.errors">{{error}}</div>
<button class="btn" :disabled="form.processing">{{form.processing ? (contact?'Sending…':signup?'Creating your account…':'Signing in…') : (contact?'Send request':signup?'Create account':'Sign in')}}</button>
</form></template></section>
</template>
