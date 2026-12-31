<script setup>
import { ArrowUpRight, ZoomIn } from 'lucide-vue-next'
defineProps({ project: { type: Object, required: true } })
defineEmits(['preview'])
</script>

<template>
  <a v-if="project.url === '/'" class="btn" href="/">Explore this site</a>
  <a v-else-if="project.url" class="btn" :href="project.url" target="_blank" rel="noopener noreferrer">
    Launch Demo <ArrowUpRight :size="18" aria-hidden="true" />
  </a>
  <button v-else class="btn" type="button" @click="$emit('preview')">
    View Preview <ZoomIn :size="18" aria-hidden="true" />
  </button>
</template>
