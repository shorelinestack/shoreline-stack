<script setup>
const rows=defineModel({type:Array,required:true})
</script>
<template>
  <div class="schedule">
    <small>Count calendar days from the actual project start. Day 0 is kickoff.</small>
    <div class="entry" v-for="(m,i) in rows" :key="i">
      <label>Milestone {{i+1}}<input v-model.trim="m.title" placeholder="Website preview" maxlength="160" required></label>
      <label>Days from start<input type="number" min="0" max="3650" v-model.number="m.days_from_start" required></label>
      <button type="button" :aria-label="'Remove milestone '+(i+1)" @click="rows.splice(i,1)">Remove</button>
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
</style>
