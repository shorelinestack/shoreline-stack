<script setup>
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import {preset} from './discounts'
const props=defineProps(['line','scope','label','externalAdd'])
const catalog=computed(()=>usePage().props.discountCatalog ?? [])
const entries=computed(()=>(props.line.discounts ?? []).filter(d=>d.scope===props.scope))
function add(id) {
  props.line.discounts ??= []
  props.line.discounts.push(preset(catalog.value.find(d=>d.id===Number(id)),props.scope))
}
</script>
<template>
  <div class="discounts">
    <div class="actions" v-if="scope!=='estimate' && (!externalAdd || catalog.length)">
      <button v-if="!externalAdd" type="button" @click="add()">+ Add {{label.toLowerCase()}}</button>
      <select v-if="catalog.length" :aria-label="label+' from catalog'" @change="add($event.target.value); $event.target.value=''">
        <option disabled selected value="">From catalog</option>
        <option v-for="d in catalog" :key="d.id" :value="d.id">{{d.description}} · {{d.type==='fixed'?'$'+d.value:d.value+'%'}}</option>
      </select>
    </div>
    <div v-for="d in entries" class="entry">
      <label>{{label}}<input required maxlength="120" placeholder="Customer-facing reason" v-model.trim="d.description"></label>
      <label>Type<select v-model="d.type"><option value="percent">%</option><option value="fixed">USD</option></select></label>
      <label>Value<input required inputmode="decimal" pattern="[0-9]{1,8}([.][0-9]{1,2})?" v-model.trim="d.value"></label>
      <button type="button" @click="line.discounts.splice(line.discounts.indexOf(d),1)">Remove discount</button>
    </div>
  </div>
</template>
<style scoped>
.discounts:empty{display:none}
.actions,.entry{display:flex;flex-wrap:wrap;align-items:center;gap:10px;font-size:14px}
.actions select{width:auto;max-width:100%}
.entry{align-items:end;margin-top:8px}
.entry label{flex:1 1 80px;min-width:0}
.entry label:first-child{flex:3 1 170px}
button{font-weight:700;color:var(--sea);min-height:38px}
</style>
