<script setup>
import {Link,router} from '@inertiajs/vue3'
defineProps(['title','columns','rows'])
function open(event,row) {
  if (!event.target.closest('a,button') && !event.ctrlKey && !event.metaKey && !event.shiftKey) row.open ? row.open() : router.visit(row.href)
}
</script>
<template>
  <div v-if="rows.length" class="records">
    <table :aria-label="title">
      <thead><tr><th v-for="column in columns" :key="column" scope="col">{{column}}</th></tr></thead>
      <tbody>
        <tr v-for="row in rows" :key="row.key??row.href" @click="open($event,row)">
          <td v-for="(column,i) in columns" :key="column" :data-label="column">
            <button v-if="!i && row.open" type="button" :aria-label="row.action" @click="row.open"><span>{{row.cells[0]}}</span><small>{{row.note}}</small></button>
            <slot v-else-if="column==='Actions'" name="actions" :row="row"/>
            <Link v-else-if="!i" :href="row.href"><span>{{row.cells[0]}}</span><small v-if="row.note">{{row.note}}</small></Link>
            <span v-else :class="{state:column==='Status'}">{{row.cells[i]}}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
  <slot v-else>No {{title.toLowerCase()}} yet.</slot>
</template>
<style scoped>
.records{margin:1rem 0;border:1px solid var(--line);border-radius:14px;overflow:hidden;background:var(--paper)}
table{width:100%;border-collapse:collapse;text-align:left;font-size:.92rem}
th,td{padding:1rem;overflow-wrap:anywhere}
th{font-size:.8rem;font-weight:650}
thead,tr:hover,tr:focus-within,.state{background:var(--wash)}
tbody tr{border-top:1px solid var(--line);cursor:pointer}
td:last-child,th:last-child{text-align:right;font-variant-numeric:tabular-nums}
a,button{display:block;text-align:left;color:var(--sea);font-weight:700}
a:hover{text-decoration:underline}
small{display:block;color:var(--ink);font-weight:400;margin-top:.25rem}
.state{display:inline-block;border:1px solid var(--line);border-radius:16px;padding:.18rem .65rem;text-transform:capitalize}
@media(max-width:760px){
table,tbody,tr{display:block}
thead{position:absolute;clip-path:inset(50%);height:1px;width:1px;overflow:hidden}
tr{padding:.75rem}
td{display:flex;justify-content:space-between;align-items:center;gap:1rem;text-align:right;padding:.3rem}
td:first-child{text-align:left;font-size:1rem}
td:not(:first-child)::before{content:attr(data-label);font-size:.8rem;font-weight:600}
}
</style>
