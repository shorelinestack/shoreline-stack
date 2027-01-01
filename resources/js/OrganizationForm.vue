<script setup>
import {ref} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {Building2, UserRound} from 'lucide-vue-next'
const props=defineProps(['organization','customerId','company'])
const org=props.organization
const endpoint=props.customerId ? '/admin/customers/'+props.customerId+'/organization' : '/profile/organization'
const editing=ref(false)
const confirming=ref(false)
const form=useForm({
  organization_id:org?.id??null,name:org?.name??props.company??'',website:org?.website??'',
  industry:org?.industry??'',phone:org?.phone??'',address:org?.address??'',city:org?.city??'',
  region:org?.region??'',postal_code:org?.postal_code??'',country:org?.country??''
})
const reverse=useForm({confirm:true})
function save(){
  form.put(endpoint,{preserveScroll:true,onSuccess:()=>{form.defaults();editing.value=false}})
}
</script>
<template>
  <section class="org-panel">
    <div class="flex items-center gap-3">
      <component :is="org?Building2:UserRound" class="shrink-0" :size="23"/>
      <div><small>{{org?'Organization':'Account type'}}</small><strong>{{org?.name??'Individual'}}</strong></div>
    </div>
    <template v-if="!editing && !confirming">
      <p v-if="org">{{[org.industry,org.city,org.country].filter(Boolean).join(' · ')}}</p>
      <button @click="editing=true">{{org?'Organization settings':'Convert to organization'}}</button>
      <button class="danger" v-if="org && customerId" @click="confirming=true">Return to individual</button>
    </template>
    <form v-if="editing" @submit.prevent="save">
      <small v-if="!org">The current customer becomes the owner. All projects and invoices stay on this account. Only an administrator can reverse this change.</small>
      <label>Organization name<input v-model="form.name" required maxlength="160" autocomplete="organization"></label>
      <label>Website<input type="url" placeholder="https://example.com" v-model="form.website" maxlength="2048"></label>
      <div class="fields">
        <label>Industry<input v-model="form.industry" maxlength="120"></label>
        <label>Business phone<input type="tel" v-model="form.phone" maxlength="40"></label>
      </div>
      <label>Billing address<input v-model="form.address" maxlength="255" autocomplete="street-address"></label>
      <div class="fields">
        <label>City<input v-model="form.city" maxlength="120"></label>
        <label>State / province<input v-model="form.region" maxlength="120"></label>
        <label>Postal code<input v-model="form.postal_code" maxlength="32"></label>
        <label>Country<input v-model="form.country" maxlength="120"></label>
      </div>
      <div role="alert" v-for="error in form.errors">{{error}}</div>
      <div class="flex flex-wrap gap-4">
        <button class="btn small" :disabled="form.processing">{{org?'Save organization':'Confirm conversion'}}</button>
        <button type="button" :disabled="form.processing" @click="form.reset();form.clearErrors();editing=false">Cancel</button>
      </div>
    </form>
    <template v-if="confirming">
      <p>Return {{org.name}} to an individual account? Organization details will be archived. The owner keeps their login, projects, estimates and billing history.</p>
      <div class="flex gap-4">
        <button class="danger" :disabled="reverse.processing" @click="reverse.delete(endpoint+'/'+org.id,{preserveScroll:true,preserveState:false})">Confirm reversal</button>
        <button :disabled="reverse.processing" @click="confirming=false">Cancel</button>
      </div>
    </template>
  </section>
</template>
<style scoped>
.org-panel{display:grid;gap:12px;grid-template-columns:minmax(0,1fr);overflow-wrap:anywhere;background:var(--paper);padding:22px;border:1px solid var(--line);border-radius:16px;margin:18px 0;text-align:left}
.org-panel button{text-align:left;font-size:14px}
.org-panel form{padding:0;border:0;grid-template-columns:minmax(0,1fr)}
.fields{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,185px),1fr))}
.danger{color:var(--alert)}
</style>
