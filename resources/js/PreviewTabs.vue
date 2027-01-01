<script setup>
const label = {'admin.localhost':'Admin tab','customer.localhost':'Customer tab'}[location.hostname] ?? 'Local preview'
function openTab(event) {
  const select = event.target
  if (select.value) window.open(select.value, '_blank', 'noopener,noreferrer')
  select.selectedIndex = 0
}
</script>

<template>
  <Teleport v-if="$page.props.previewTabs" to="body">
    <div class="dev-bar" role="region" aria-label="Local development">
      <strong>Dev panel</strong>
      <select aria-label="Open local test tab" @change="openTab">
        <option disabled selected value="">{{label}}</option>
        <option value="http://admin.localhost:8190/admin">Admin dashboard ↗</option>
        <option value="http://customer.localhost:8190/profile">Customer profile ↗</option>
        <option value="http://customer.localhost:8190/contact">Customer inquiry ↗</option>
        <option value="http://127.0.0.1:8025/">Mailpit ↗</option>
      </select>
    </div>
  </Teleport>
</template>

<style scoped>
:global(body:has(.dev-bar)){--dev-height:calc(44px + env(safe-area-inset-bottom));padding-bottom:var(--dev-height)}
:global(html:has(.dev-bar)){scroll-padding-bottom:calc(52px + env(safe-area-inset-bottom))}
.dev-bar{position:fixed;inset:auto 0 0;z-index:18;display:flex;gap:14px;align-items:center;padding:0 16px env(safe-area-inset-bottom);height:var(--dev-height);background:#102047;color:white;border-top:1px solid #48608d}
strong{font-size:11px;text-transform:uppercase;letter-spacing:.1em;color:#bdd6ff}
.dev-bar select,.dev-bar option{color-scheme:light;background:#fff;color:#102047;font-size:14px;font-weight:600}
.dev-bar select{width:min(13rem,58vw);height:34px;padding:4px 8px;border:1px solid #718bbf;border-radius:6px;cursor:pointer}
.dev-bar select:focus-visible{outline:2px solid #9fc9ff;outline-offset:2px}
</style>
