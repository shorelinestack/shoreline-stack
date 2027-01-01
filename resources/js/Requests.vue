<script setup>
import RecordTable from './RecordTable.vue'
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import {Head, Link} from '@inertiajs/vue3'
import Forms from './Forms.vue'
const props=defineProps(['requests','creating','received','reference'])
const dateText = value => new Date(value.replace(' ', 'T')+'Z').toLocaleString()
const page=usePage()
const selected=computed(()=>props.requests.find(r=>String(r.id)===new URL(page.url,location.origin).searchParams.get('id')))
const rows=computed(()=>props.requests.map(r=>({href:'/requests?id='+r.id,cells:['INQ-'+String(r.id).padStart(5,'0'),r.type.replaceAll('_',' '),r.status.replaceAll('_',' '),dateText(r.created_at)]})))
</script>

<template>
  <Head :title="(creating ? 'New request' : 'My requests') + ' | Shoreline Stack'" />
  <main v-if="creating" class="wrap py-10">
    <Link href="/requests">← My requests</Link>
    <h1 class="mt-4">New request</h1>
    <Forms :workspace="true" section="contact" :key="$page.url" />
  </main>
  <main v-else class="wrap py-10">
    <div class="flex flex-wrap justify-between items-center gap-4 mb-6">
      <h1>My requests</h1>
      <Link class="btn small" href="/requests/create?type=consultation">Request a call</Link>
    </div>
    <div v-if="received" role="status" class="panel mb-5">
      <strong>Request received</strong> · {{ reference }}
      <p v-if="received==='consultation'">Your time is pending confirmation. We’ll email you to confirm.</p>
    </div>
    <p v-if="!requests.length">Requests you submit while signed in will appear here.</p>
    <RecordTable v-if="!selected && requests.length" title="Requests" :columns="['Request','Type','Status','Submitted']" :rows="rows" />
    <Link v-if="selected" href="/requests">← Back to requests</Link>
    <article v-for="r in selected?[selected]:[]" :key="r.id" class="panel my-4 break-words">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <strong class="capitalize">INQ-{{String(r.id).padStart(5,'0')}} · {{r.type}}</strong>
        <span class="font-semibold">{{r.status}}</span>
      </div>
      <small>{{dateText(r.created_at)}}</small>
      <p class="whitespace-pre-wrap">{{r.message}}</p>
      <p v-if="r.platform">Requested via {{r.platform}} for {{dateText(r.preferred_at)}} local time.</p>
    </article>
    <Link href="/requests/create">Start a new request →</Link>
  </main>
</template>
