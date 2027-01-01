<script setup>
defineProps(['offer'])
</script>
<template>
      <p><strong>Scope of work</strong><br>{{offer.scope}}</p>
      <p v-if="offer.estimated_start"><strong>Estimated start</strong> · {{offer.estimated_start}}</p>
      <p v-if="offer.milestones?.length"><strong>Milestones · calendar days from project start</strong></p>
      <p v-for="m in offer.milestones">Day {{m.days_from_start}} · {{m.title}}</p>
      <p v-if="offer.requirements"><strong>Customer requirements</strong><br>{{offer.requirements}}</p>
      <p v-if="offer.blockers"><strong>Potential blockers</strong><br>{{offer.blockers}}</p>
</template>
<style scoped>
p{white-space:pre-wrap;margin:6px 0;overflow-wrap:anywhere}
</style>
