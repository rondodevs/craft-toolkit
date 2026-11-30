<script setup lang="ts">
export type StatusTone = 'neutral' | 'success' | 'warning' | 'error' | 'pending'

// The state of an action or a check, in one line: a dot for the tone, then the message
interface StatusLineProps {
  message: string
  error?: boolean
  tone?: StatusTone
}

const props = defineProps<StatusLineProps>()

const current = computed<StatusTone>(() => props.error ? 'error' : props.tone ?? 'neutral')
const text = computed(() => props.message.charAt(0).toUpperCase() + props.message.slice(1))
</script>

<template>
  <p class="toolkitStatusLine" :class="`tone-${current}`" role="status">
    <span class="dot" aria-hidden="true" />
    <span class="visually-hidden">{{ t('Status:') }}</span>
    <span class="message">{{ text }}</span>
  </p>
</template>

<style scoped>
.toolkitStatusLine {
  display: flex;
  align-items: baseline;
  gap: var(--tk-space-2);
  margin: 0;
  font-weight: 600;
}

/* Empty: still in the page, so a screen reader announces the first message */
.toolkitStatusLine:has(.message:empty) {
  display: none;
}

.dot {
  flex: none;
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: var(--gray-300, #a3adb8);
  transform: translateY(-0.0625rem);
}

.tone-success {
  color: var(--tk-tone-success-fg);
}

.tone-success .dot {
  background: currentcolor;
}

.tone-warning {
  color: var(--tk-tone-warning-fg);
}

.tone-warning .dot {
  background: currentcolor;
}

.tone-error {
  color: var(--tk-tone-error-fg);
}

.tone-error .dot {
  background: currentcolor;
}

.tone-pending .dot {
  background: var(--tk-tone-info-fg);
  animation: pulse 1s ease-in-out infinite alternate;
}

@keyframes pulse {
  to {
    opacity: 0.3;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tone-pending .dot {
    animation: none;
  }
}
</style>
