<script setup>
import { computed, nextTick, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { ArrowUpRight, CheckCircle2, Circle, Flag, Link2, MessageSquare } from 'lucide-vue-next'

const emit = defineEmits(['discuss'])
const props = defineProps({tab:String, project: {type:Object, required:true}, isAdmin:Boolean, canEdit:Boolean})
const endpoint = computed(() => '/work/projects/' + props.project.id)
const manage = computed(() => props.isAdmin && props.canEdit)
const statuses = {
  pending:'Pending', in_progress:'In progress', in_review:'In review', completed:'Completed', on_hold:'On hold'
}
const milestones = computed(() => props.project.milestones ?? [])
const completed = computed(() => milestones.value.filter(item => item.status === 'completed').length)
const titles = computed(() => new Map(milestones.value.map(item => [Number(item.id), item.title])))
const comments = computed(() => [...(props.project.comments ?? [])].sort((a,b) => b.id - a.id))
const links = useForm({production_url:props.project.production_url ?? '', preview_url:props.project.preview_url ?? ''})
const milestone = useForm({title:'', due_date:'', status:'pending'})
const comment = useForm({request_id:crypto.randomUUID(), body:'', milestone_id:null})
const editing = ref(null)
const titleInput = ref(null)
const commentInput = ref(null)
const linkFields = { production_url:'Production', preview_url:'Preview' }
const destinations = computed(() => Object.entries(linkFields).flatMap(([key, label]) => {
  try {
    const url = new URL(props.project[key])
    if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password) return []
    return [{label, href:url.href, host:url.host}]
  } catch { return [] }
}))
function date(value) {
  // Due dates belong to the calendar. Server timestamps without an offset are UTC.
  const input = value.length === 10 ? value+'T12:00:00' : value.replace(' ','T').replace(/^(.*T[\d:.]+)$/,'$1Z')
  const time = new Date(input)
  return Number.isNaN(time.valueOf()) ? '' : time.toLocaleString('en-US', {
    dateStyle:'medium', ...(value.length === 10 ? {} : {timeStyle:'short'})
  })
}
function saveLinks() {
  if (!manage.value || links.processing) return
  links.patch(endpoint.value+'/links', {preserveScroll:true})
}
function editMilestone(item = null) {
  if (!manage.value || milestone.processing) return
  editing.value = item?.id ?? null
  milestone.clearErrors()
  milestone.title = item?.title ?? ''
  milestone.due_date = item?.due_date?.slice(0,10) ?? ''
  milestone.status = item?.status ?? 'pending'
  nextTick(() => titleInput.value?.focus())
}
function saveMilestone() {
  if (!manage.value || milestone.processing) return
  const path = endpoint.value+'/milestones'
  const options = {
    preserveScroll:true,
    onSuccess: () => {
      milestone.title = ''
      milestone.status = 'pending'
      milestone.due_date = ''
      editing.value = null
    }
  }
  if (editing.value) milestone.patch(path+'/'+editing.value, options)
  else milestone.post(path, options)
}
function discuss(item) {
  comment.milestone_id = item.id
  emit('discuss')
  nextTick(()=>commentInput.value?.focus())
}
function postComment() {
  if (!props.canEdit || comment.processing || !comment.body.trim()) return
  comment.post(endpoint.value+'/comments', {
    preserveScroll:true,
    onSuccess: () => {
      comment.body = ''
      comment.milestone_id = null
      comment.request_id = crypto.randomUUID()
    }
  })
}
</script>

<template>
  <section class="collaboration" data-testid="project-collaboration" aria-label="Project collaboration">
    <div v-show="tab==='overview'" v-if="manage || destinations.length" class="links">
      <div class="line">
        <h3><Link2 :size="19" aria-hidden="true"/> Project links</h3>
        <a v-for="link in destinations" :key="link.label" :href="link.href" target="_blank" rel="noopener noreferrer">
          <span>{{link.label}} · {{link.host}}</span> <ArrowUpRight aria-hidden="true" :size="16"/>
          <span class="sr-only">Opens in a new tab</span>
        </a>
      </div>
      <form v-if="manage" data-testid="project-links" aria-label="Project links" @submit.prevent="saveLinks">
        <label v-for="(name,key) in linkFields" :key="key">{{name}} URL
          <input :name="key" type="url" v-model.trim="links[key]" placeholder="https://" maxlength="2048"
                 :disabled="links.processing" autocapitalize="none" spellcheck="false">
        </label>
        <button class="btn small secondary" :disabled="links.processing || !links.isDirty">Save links</button>
        <small>These links are shared with the customer. Prefer HTTPS and leave out credentials.</small>
        <div v-for="(error,key) in links.errors" :key="key" role="alert">{{error}}</div>
      </form>
    </div>
    <div>
      <section v-show="tab==='milestones'" aria-label="Milestones">
        <div class="line">
          <h3><Flag :size="19" aria-hidden="true"/> Milestones</h3>
          <small v-if="milestones.length">{{completed}} of {{milestones.length}} complete</small>
        </div>
        <progress v-if="milestones.length" aria-label="Completed milestones" :value="completed" :max="milestones.length"></progress>
        <small v-else>No milestones yet.</small>
        <ol>
          <li v-for="item in milestones" :key="item.id" class="milestone" :class="{selected:editing===item.id}">
            <CheckCircle2 v-if="item.status==='completed'" :size="18" aria-hidden="true"/>
            <Circle v-else :size="18" aria-hidden="true"/>
            <div>
              <div class="line"><strong>{{item.title}}</strong><span class="pill">{{statuses[item.status]}}</span></div>
              <small v-if="item.due_date">Due {{date(item.due_date.slice(0,10))}}</small>
              <small v-else-if="item.days_from_start!=null">Day {{item.days_from_start}} from project start</small>
              <small v-if="item.completed_at">Completed {{date(item.completed_at)}}</small>
              <div class="line actions" v-if="canEdit">
                <button v-if="manage" :disabled="milestone.processing" @click="editMilestone(item)">Edit milestone</button>
                <button :disabled="comment.processing" @click="discuss(item)">Discuss</button>
              </div>
            </div>
          </li>
        </ol>
        <form v-if="manage" data-testid="milestone-form" aria-label="Milestone details" @submit.prevent="saveMilestone">
          <label>Milestone title<input ref="titleInput" name="title" maxlength="160" required v-model="milestone.title" :disabled="milestone.processing"></label>
          <div class="pair">
            <label>Due date (optional)<input type="date" name="due_date" v-model="milestone.due_date" :disabled="milestone.processing"></label>
            <label>Milestone status<select name="status" v-model="milestone.status" :disabled="milestone.processing">
              <option v-for="(name,key) in statuses" :key="key" :value="key">{{name}}</option>
            </select></label>
          </div>
          <div v-for="(error,key) in milestone.errors" :key="key" role="alert">{{error}}</div>
          <div class="line">
            <button class="btn small" :disabled="milestone.processing || !milestone.title.trim()">{{editing?'Save milestone':'Add milestone'}}</button>
            <button v-if="editing" type="button" @click="editMilestone()" :disabled="milestone.processing">Cancel</button>
          </div>
        </form>
      </section>
      <section v-show="tab==='communication'" aria-label="Project discussion">
        <h3><MessageSquare :size="19" aria-hidden="true"/> Project discussion</h3>
        <form v-if="canEdit" data-testid="project-comment" aria-label="New project comment" @submit.prevent="postComment">
          <label>Topic<select name="milestone_id" v-model="comment.milestone_id" :disabled="comment.processing">
            <option :value="null">Entire project</option>
            <option v-for="item in milestones" :key="item.id" :value="item.id">{{item.title}}</option>
          </select></label>
          <label>Comment<textarea ref="commentInput" name="body" rows="3" required maxlength="4000" v-model="comment.body" :disabled="comment.processing"></textarea></label>
          <small>Shared with the customer and studio. Leave out passwords and sensitive data.</small>
          <div v-for="(error,key) in comment.errors" :key="key" role="alert">{{error}}</div>
          <button class="btn small" :disabled="comment.processing || !comment.body.trim()">Post comment</button>
        </form>
        <small v-if="!comments.length">No comments yet.</small>
        <ol v-else aria-label="Comments, newest first">
          <li v-for="entry in comments" :key="entry.id">
            <div class="line">
              <strong>{{entry.author_name}} <span v-if="entry.is_admin" class="pill">Studio</span></strong>
              <small>{{date(entry.created_at)}}</small>
            </div>
            <small v-if="entry.milestone_id">Milestone · {{titles.get(Number(entry.milestone_id)) || 'Unavailable'}}</small>
            <p>{{entry.body}}</p>
          </li>
        </ol>
      </section>
    </div>
  </section>
</template>

<style scoped>
.collaboration{margin:24px 0;overflow-wrap:anywhere}
.columns,.pair{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px}
.pair{gap:12px;align-items:end}
.line,h3,a{display:flex;align-items:center;gap:10px}
.line{flex-wrap:wrap;justify-content:space-between}
h3{font-size:1.25rem;margin:0}
svg{color:var(--sea);flex-shrink:0}
.links{margin-bottom:22px}
.links h3{margin-right:auto}
a{background:var(--wash);padding:8px 12px;border-radius:10px;font-size:14px;max-width:100%}
progress{display:block;width:100%;height:7px;accent-color:var(--sea);margin:14px 0 2px}
section>small{margin:12px 0}
li{border-bottom:1px solid var(--line);padding:14px 0}
.milestone{display:grid;grid-template-columns:auto minmax(0,1fr);gap:9px}
.milestone>svg{margin-top:4px}
.selected{border-color:var(--sea)}
.actions{font-size:13px;justify-content:start;gap:16px;margin-top:5px}
.pill{background:var(--sky);color:var(--sea);border-radius:15px;font-size:12px;font-weight:750;padding:3px 9px}
p{white-space:pre-wrap;margin:6px 0 0}
form{padding:16px;gap:12px;grid-template-columns:minmax(0,1fr);margin-top:14px}
.links form{grid-template-columns:repeat(2,minmax(0,1fr)) auto;align-items:end}
.links form small,.links [role=alert]{grid-column:1/-1}
label,input,textarea,select,form{min-width:0;max-width:100%}
button:disabled{opacity:.55;cursor:default}
@media(max-width:900px){.columns,.links form{grid-template-columns:minmax(0,1fr)}}
@media(max-width:530px){.pair{grid-template-columns:minmax(0,1fr)}}
</style>
