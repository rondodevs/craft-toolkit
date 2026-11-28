<script setup lang="ts">
interface BadgeProps {
  tone?: 'neutral' | 'ok' | 'missing' | 'warning'
}

withDefaults(defineProps<BadgeProps>(), {
  tone: 'neutral',
})
</script>

<template>
  <span class="toolkitBadge" :class="`tone-${tone}`">
    <slot />
  </span>
</template>

<style scoped>
.toolkitBadge {
  display: inline-block;
  padding: var(--tk-space-hair) var(--tk-space-2);
  border-radius: 0.25rem;
  background: var(--gray-100, #e7edf4);
  color: var(--text-color, #344252);
  font-size: 0.8125rem;
  font-weight: 600;
  line-height: 1.25;
  overflow-wrap: anywhere;
}

.tone-ok {
  background: #dcf4e8;
  color: #16543b;
}

.tone-missing {
  background: #fbe4e4;
  color: #8c2020;
}

.tone-warning {
  background: #fff0cf;
  color: #67420e;
}
</style>
