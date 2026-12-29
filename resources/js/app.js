import '@fontsource-variable/manrope'
import '../css/app.css'
import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import Site from './Site.vue'
createInertiaApp({
  resolve: () => Site,
  setup({el, App, props, plugin}) {
    createApp({render:()=>h(App, props)}).use(plugin).mount(el)
  }
})
