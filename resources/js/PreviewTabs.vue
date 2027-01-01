<script setup>
const label = {'admin.localhost':'Admin tab','customer.localhost':'Customer tab'}[location.hostname] ?? 'Local preview'
function openTab(event) {
  const select = event.target
  if (select.value) window.open(select.value, '_blank', 'noopener,noreferrer')
  select.selectedIndex = 0
}
</script>

<template>
  <select v-if="$page.props.previewTabs" class="preview-tabs" aria-label="Open local test tab" @change="openTab">
    <option disabled selected value="">{{label}}</option>
    <option value="http://admin.localhost:8190/admin">Admin dashboard ↗</option>
    <option value="http://customer.localhost:8190/profile">Customer profile ↗</option>
    <option value="http://customer.localhost:8190/contact">Customer inquiry ↗</option>
    <option value="http://127.0.0.1:8025/">Mailpit ↗</option>
  </select>
</template>

<style scoped>
select.preview-tabs {width:auto;max-width:9rem;font-size:13px;padding:7px;border:1px solid currentColor;border-radius:8px}
@media(max-width:1150px){select.preview-tabs{display:none}}
</style>
