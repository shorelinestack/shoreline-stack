<script setup>
defineProps(['form'])
</script>

<template>
  <label>Company name (optional)
    <input v-model.trim="form.company" autocomplete="organization" maxlength="160">
  </label>
  <label>Company website (optional)
    <input v-model.trim="form.company_website" inputmode="url" autocomplete="url" placeholder="example.com" maxlength="2048">
  </label>
</template>
