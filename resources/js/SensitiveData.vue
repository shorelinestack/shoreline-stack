<script setup>
import { ref, onUnmounted } from 'vue'
import { LockKeyhole } from 'lucide-vue-next'
import axios from 'axios'

const props = defineProps({projectId: Number})
const url = '/work/projects/' + props.projectId + '/sensitive-data'
const note = ref('')
const open = ref(false)
const busy = ref(false)
const status = ref('')
function hide() {
  note.value = ''
  open.value = false
  status.value = ''
}
async function submit() {
  if (busy.value) return
  busy.value = true
  status.value = ''
  try {
    if (open.value) {
      const {data} = await axios.patch(url, {note:note.value})
      if (!data.saved) throw new Error()
      hide()
      status.value = 'Saved and hidden.'
    } else {
      const {data} = await axios.get(url)
      if (!Object.hasOwn(data,'note')) throw new Error()
      note.value = data.note ?? ''
      open.value = true
    }
  } catch {
    status.value = open.value ? 'Could not save. Please retry.' : 'Could not reveal the note. Check your session.'
  } finally {
    busy.value = false
  }
}
onUnmounted(hide)
</script>

<template>
  <section class="private-note" aria-label="Project Sensitive Data">
    <h3 class="flex items-center gap-2"><LockKeyhole :size="17"/>Project Sensitive Data</h3>
    <small>Admins only · Encrypted in the database</small>
    <label v-if="open">Sensitive note
      <textarea v-model="note" :disabled="busy" rows="5" maxlength="4000" autocomplete="off" spellcheck="false" autocapitalize="off" data-gramm="false"></textarea>
      <small>{{note.length}} / 4000 · Save an empty note to clear it.</small>
    </label>
    <div class="flex gap-3 items-center flex-wrap">
      <button type="button" class="btn small" :disabled="busy" @click="submit">{{open?'Save and hide':'Reveal note'}}</button>
      <button v-if="open" type="button" class="btn small secondary" :disabled="busy" @click="hide">Discard and hide</button>
      <small role="status">{{status}}</small>
    </div>
  </section>
</template>

<style scoped>
.private-note{display:grid;gap:.65rem;padding:1rem;border:1px solid currentColor;border-radius:12px}
.private-note textarea{display:block;width:100%;margin:.5rem 0}
</style>
