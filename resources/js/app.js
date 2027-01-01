import '@fontsource-variable/manrope'
import '../css/app.css'
import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
const pages = import.meta.glob(['./Site.vue', './Requests.vue', './Accounts.vue', './Admin.vue', './Work.vue', './WorkCreate.vue', './EstimateDetail.vue', './Ledger.vue', './Webhooks.vue', './Inquiry.vue', './Customer.vue', './Catalog.vue'])
createInertiaApp({
  resolve: async name => {
    const { default: page } = await pages[`./${name}.vue`]()
    if (name !== 'Site') page.layout = (await import('./StudioLayout.vue')).default
    return page
  },
  setup({el, App, props, plugin}) {
    createApp({render:()=>h(App, props)}).use(plugin).mount(el)
    document.getElementById('profile-loading')?.remove()
  }
})
