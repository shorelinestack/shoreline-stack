<script setup>
import {ref} from 'vue'
import {CircleHelp, Maximize2, X} from 'lucide-vue-next'

const props=defineProps({
  title:String,field:{type:String,default:'scope'},label:{type:String,default:'Scope of work'},
  placeholder:String,optional:Boolean
})
const scope=defineModel({type:[String,null],required:true})
const emit=defineEmits(['saved'])
const editor=ref(null)
const help=ref(null)
const draft=ref('')
function open() {
  draft.value=scope.value ?? ''
  editor.value.showModal()
}
function save() {
  if (!props.optional && !draft.value.trim()) return
  scope.value=draft.value
  emit('saved')
  editor.value.close()
}
defineExpose({open})
</script>

<template>
  <div class="scope">
    <div class="toolbar">
      <div class="heading">
        <label :for="field+'-preview'">{{label}}</label>
        <button v-if="!optional" type="button" class="help" aria-label="Scope of work help" @click="help.showModal()"><CircleHelp :size="18"/></button>
      </div>
      <button type="button" class="expand" :aria-label="optional?'Expand editor · '+label:'Expand editor'" aria-haspopup="dialog" @click="open"><Maximize2 :size="15"/> Expand editor</button>
    </div>
    <textarea v-if="optional" :id="field+'-preview'" v-model="scope" rows="4" maxlength="4000" :placeholder="placeholder"></textarea>
    <textarea v-else id="scope-preview" rows="3" readonly aria-haspopup="dialog" :value="scope" placeholder="Click to describe the work and acceptance criteria" @click="open" @keydown.enter.prevent="open" @keydown.space.prevent="open"></textarea>

    <dialog ref="editor" class="scope-dialog" :aria-labelledby="field+'-title'">
      <header class="heading">
        <h2 :id="field+'-title'">{{label}}</h2>
        <button v-if="!optional" type="button" class="help" aria-label="Scope of work help" @click="help.showModal()"><CircleHelp :size="21"/></button>
      </header>
      <div class="writing">
        <p>{{title || 'New estimate'}}</p>
        <textarea v-model="draft" autofocus maxlength="4000" :aria-label="'Edit '+label.toLowerCase()" :placeholder="placeholder || 'Describe the deliverables, requirements, acceptance criteria and exclusions…'"></textarea>
      </div>
      <footer class="toolbar">
        <small>{{draft.length.toLocaleString('en-US')}} / 4,000 characters</small>
        <div class="heading">
          <button class="btn secondary small" type="button" @click="editor.close()">Cancel</button>
          <button class="btn small" type="button" :disabled="!optional && !draft.trim()" @click="save">Save {{field}}</button>
        </div>
      </footer>
    </dialog>

    <dialog v-if="!optional" ref="help" class="guide" aria-labelledby="guide-title">
      <header class="toolbar">
        <h2 id="guide-title">Writing a scope of work</h2>
        <button type="button" aria-label="Close help" autofocus @click="help.close()"><X :size="22"/></button>
      </header>
      <div class="guide-body">
        <p>The customer will review this text before accepting the estimate. Start with their request and spell out what you’ll deliver and how they can check it.</p>
        <h3>What to include</h3>
        <ul>
          <li><strong>Overview.</strong> What problem will the project solve?</li>
          <li><strong>Deliverables and requirements.</strong> List the pages, features, integrations and quantities included.</li>
          <li><strong>Acceptance criteria.</strong> Describe what the customer can test to confirm the work is complete.</li>
          <li><strong>Assumptions and exclusions.</strong> Identify what the customer supplies, revision limits and work priced separately.</li>
        </ul>
        <p>Enter pricing, completion date and payment terms in their own estimate fields. Use the project for milestones, progress, preview links and discussions.</p>
        <section>
          <h3>Example · Landscaping website</h3>
          <p><strong>Goal.</strong> Help homeowners review past work and request a quote from their phone.</p>
          <p><strong>Deliverables.</strong> Build five responsive pages covering Home, About, Services, Gallery and Contact. Include up to 20 photos and a form that sends quote requests to the business inbox.</p>
          <p><strong>Acceptance.</strong> On mobile and desktop, visitors can open each page and enlarge gallery photos. The form flags missing required fields. A valid test request displays a confirmation and arrives in the designated inbox.</p>
          <p><strong>Assumptions.</strong> The customer supplies the logo, copy and photos before work begins. One round of revisions is included. Hosting and online booking are excluded.</p>
        </section>
        <h3>When the scope changes</h3>
        <p>If the customer later requests online booking for a $1,500 website, keep the accepted scope intact. Create a supplemental estimate on the same project for the additional $500. Once approved, the total project value is $2,000.</p>
      </div>
    </dialog>
  </div>
</template>

<style scoped>
.scope{min-width:0}
.scope>textarea{width:100%;margin-top:5px}
.toolbar,.heading,.expand,.help{display:flex;align-items:center;gap:8px}
.toolbar{justify-content:space-between;flex-wrap:wrap}
.help,.expand{color:var(--sea);font-size:14px;font-weight:650;min-height:32px}
.help{padding:5px}
#scope-preview{cursor:pointer;resize:none;margin-top:5px}
#scope-preview:hover{border-color:var(--sea)}
dialog{margin:auto;padding:0;color:var(--ink);background:var(--paper);border:0;overflow:hidden}
dialog[open]{display:flex;flex-direction:column}
dialog::backdrop{background:rgb(6 20 43 / .6)}
:global(html:has(.scope dialog[open])){overflow:hidden}
.scope-dialog{position:fixed;inset:0;width:min(1060px,100cqw,94vw);max-width:none;height:min(840px,86dvh);max-height:none;border-radius:16px;box-shadow:0 24px 70px rgb(6 20 43 / .25)}
header,footer{padding:14px clamp(14px,3vw,28px);border-bottom:1px solid var(--line);flex:none}
footer{border-top:1px solid var(--line);border-bottom:0}
footer .heading{margin-left:auto}
h2{margin:0;font-size:clamp(18px,3vw,24px);font-weight:750}
.writing{display:flex;flex-direction:column;width:min(100%,1050px);margin:auto;flex:1;min-height:0;padding:clamp(12px,3vw,32px);gap:12px}
.writing p{margin:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:none;font-weight:650}
.writing textarea{flex:1;min-height:0;resize:none;font-size:17px;line-height:1.7;padding:clamp(14px,3vw,30px)}
.guide{width:min(680px,94vw);max-height:90dvh;border-radius:16px}
.guide header,.guide-body{padding:18px 22px}
.guide-body{overflow:auto;overscroll-behavior:contain;line-height:1.6}
.guide-body h3{margin:18px 0 6px;font-weight:750;font-size:17px}
.guide-body ul{padding-left:20px;list-style:disc}
.guide-body li,.guide-body p+p{margin-top:8px}
.guide-body section{background:var(--wash);padding:16px;margin-top:16px;border-radius:12px}
.guide-body section h3{margin-top:0}
</style>
