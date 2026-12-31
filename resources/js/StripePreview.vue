<script setup>
import {ref} from 'vue'
import axios from 'axios'
const props = defineProps({draft:Object})
const url = ref('')
const busy = ref(false)
const error = ref('')
async function preview(){
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const {data} = await axios.post('/admin/invoice-drafts/'+props.draft.id+'/stripe-preview',{version:props.draft.version})
    if (data.total !== props.draft.amount_cents || !data.url?.startsWith('https://invoice.stripe.com/')) throw new Error()
    url.value = data.url
  } catch {
    error.value = 'Could not verify the test invoice. Reload and check the draft version.'
  } finally {
    busy.value = false
  }
}
</script>
<template>
  <div class="grid gap-2 my-3">
    <small>Stripe sandbox · Fictional customer, generic service names and pretax amounts only. No email or portal update.</small>
    <a v-if="url" :href="url" target="_blank" rel="noopener noreferrer">Open test invoice ↗</a>
    <button v-else type="button" class="btn small secondary justify-self-start" :disabled="busy" @click="preview">{{busy?'Checking Stripe…':'Create Stripe test invoice'}}</button>
    <small v-if="error" role="alert">{{error}}</small>
  </div>
</template>
