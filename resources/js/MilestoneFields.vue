<script setup>
import {nextTick, ref} from 'vue'
import {ArrowUp, ArrowDown} from 'lucide-vue-next'

const notice=ref('')
const list=ref(null)
async function move(index,delta) {
  const target=index+delta
  if(target<0 || target>=rows.value.length) return
  const [item]=rows.value.splice(index,1)
  rows.value.splice(target,0,item)
  notice.value=(item.title || 'Milestone')+' moved to position '+(target+1)+' of '+rows.value.length
  await nextTick()
  const controls=list.value.querySelectorAll('.controls')[target]
  const button=controls.querySelector(delta<0?'.up':'.down')
  const focus=button.disabled ? controls.querySelector('button:enabled') : button
  focus?.focus()
}
const rows=defineModel({type:Array,required:true})
</script>
<template>
  <div class="schedule" ref="list">
    <span class="sr-only" aria-live="polite">{{notice}}</span>
    <small>Count calendar days from the actual project start. Day 0 is kickoff.</small>
    <small v-if="rows.length>1">Reordering keeps each milestone’s timing unchanged.</small>
    <div class="entry" v-for="(m,i) in rows" :key="i">
      <label>Milestone {{i+1}}<input v-model.trim="m.title" placeholder="Website preview" maxlength="160" required></label>
      <label>Days from start<input type="number" min="0" max="3650" v-model.number="m.days_from_start" required></label>
      <div class="controls">
        <button type="button" class="up" :disabled="i===0" :aria-label="'Move milestone '+(i+1)+' up'" title="Move up" @click="move(i,-1)"><ArrowUp :size="17" aria-hidden="true"/></button>
        <button type="button" class="down" :disabled="i===rows.length-1" :aria-label="'Move milestone '+(i+1)+' down'" title="Move down" @click="move(i,1)"><ArrowDown :size="17" aria-hidden="true"/></button>
        <button type="button" :aria-label="'Remove milestone '+(i+1)" @click="rows.splice(i,1)">Remove</button>
      </div>
    </div>
    <button type="button" :disabled="rows.length>=50" @click="rows.push({title:'',days_from_start:''})">+ Add milestone</button>
  </div>
</template>
<style scoped>
.schedule{display:grid;gap:12px}
.entry{display:flex;align-items:end;flex-wrap:wrap;gap:10px}
.entry label{min-width:0;flex:1 1 130px}
.entry label:first-child{flex:3 1 260px}
button{justify-self:start;font-weight:700;color:var(--sea);font-size:14px;min-height:36px}
.controls{display:flex;align-items:center;gap:6px}
.up,.down{display:grid;place-items:center;width:36px;border:1px solid var(--line);border-radius:8px}
button:disabled{opacity:.35;cursor:default}
</style>
