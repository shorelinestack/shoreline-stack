<script setup>
import {Head, Link} from '@inertiajs/vue3'
defineProps(['requests'])
const dateText = value => new Date(value.replace(' ', 'T')+'Z').toLocaleString()
</script>

<template>
  <Head title="My requests | Shoreline Stack" />
  <main class="wrap py-10">
    <div class="flex flex-wrap justify-between items-center gap-4 mb-6">
      <h1>My requests</h1>
      <Link class="btn small" href="/contact?type=consultation">Request a call</Link>
    </div>
    <p v-if="!requests.length">Requests you submit while signed in will appear here.</p>
    <article v-for="r in requests" :key="r.id" class="panel my-4 break-words">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <strong class="capitalize">INQ-{{String(r.id).padStart(5,'0')}} · {{r.type}}</strong>
        <span class="font-semibold">{{r.status}}</span>
      </div>
      <small>{{dateText(r.created_at)}}</small>
      <p class="whitespace-pre-wrap">{{r.message}}</p>
      <p v-if="r.platform">Requested via {{r.platform}} for {{dateText(r.preferred_at)}} local time.</p>
    </article>
    <Link href="/contact">Start a new request →</Link>
  </main>
</template>
