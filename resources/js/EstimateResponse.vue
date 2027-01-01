<script setup>
import {ref} from 'vue'
import {useForm} from '@inertiajs/vue3'
const props=defineProps(['id','busy','version'])
const editing=ref(false)
const form=useForm({estimate_version:props.version,decision:'needs_revision',reason:''})
function send(){
  form.post('/work/estimates/'+props.id+'/decision',{preserveState:'errors'})
}
</script>
<template>
  <form v-if="editing" @submit.prevent="send">
    <label>What would you like to change?
      <textarea v-model="form.reason" rows="4" required maxlength="1000" placeholder="Tell us about changes to the scope, budget, or timeline."/>
    </label>
    <small>Your estimate will be on hold while we review your request.</small>
    <p v-for="error in form.errors" role="alert">{{error}}</p>
    <div class="flex flex-wrap gap-3">
      <button class="btn small" :disabled="form.processing || !form.reason.trim()">{{form.processing?'Sending…':'Send request'}}</button>
      <button class="btn small secondary" type="button" :disabled="form.processing" @click="form.reset();form.clearErrors();editing=false">Cancel</button>
    </div>
  </form>
  <div v-else class="flex flex-wrap items-center gap-3">
    <slot name="accept"/>
    <button type="button" class="btn secondary" :disabled="busy" @click="editing=true">Request changes</button>
    <slot name="decline"/>
  </div>
</template>
<style scoped>
form,label{display:grid;gap:10px;font-weight:600}
textarea{width:100%;padding:12px;border:1px solid var(--line);border-radius:10px;font-weight:400;background:var(--paper)}
[role=alert]{color:#bd3943}
</style>
