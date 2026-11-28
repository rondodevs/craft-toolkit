<script setup lang="ts">
export type CalloutTone = 'neutral' | 'info' | 'success' | 'warning' | 'error'

// A message about the whole screen or section: a mode it runs in, a state, a problem
interface CalloutProps {
  tone?: CalloutTone
  title?: string
  // Announced when it changes: for a state that updates after an action
  live?: boolean
}

const props = withDefaults(defineProps<CalloutProps>(), {
  tone: 'info',
})

// The tone is in the words too, not only in the color
const toneLabels: Record<CalloutTone, string> = {
  neutral: 'Note',
  info: 'Info',
  success: 'Done',
  warning: 'Warning',
  error: 'Error',
}

const icons: Record<CalloutTone, string> = {
  neutral: 'M12 8h.01M11 12h1v4h1',
  info: 'M12 8h.01M11 12h1v4h1',
  success: 'm8 12.5 2.5 2.5L16 9.5',
  warning: 'M12 8v4.5M12 16h.01',
  error: 'm9 9 6 6m0-6-6 6',
}

const role = computed(() => props.live ? (props.tone === 'error' ? 'alert' : 'status') : undefined)
</script>

<template>
  <div class="toolkitCallout" :class="`tone-${tone}`" :role>
    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
      <path v-if="tone === 'warning'" d="M10.3 3.9 2.6 17.4A2 2 0 0 0 4.3 20.4h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
      <circle v-else cx="12" cy="12" r="9" />
      <path :d="icons[tone]" />
    </svg>
    <div class="body">
      <span class="visually-hidden">{{ toneLabels[tone] }}: </span>
      <strong v-if="title" class="title">{{ title }}</strong>
      <slot />
    </div>
    <div v-if="$slots.actions" class="actions">
      <slot name="actions" />
    </div>
  </div>
</template>

<style scoped>
.toolkitCallout {
  display: flex;
  align-items: flex-start;
  gap: var(--tk-space-3, 0.75rem);
  margin-block: 0 var(--tk-space-5, 1.5rem);
  padding: var(--tk-space-3, 0.75rem) var(--tk-space-4, 1rem);
  border: 1px solid var(--tone-border);
  border-radius: var(--tk-radius, 5px);
  background: var(--tone-bg);
  color: var(--text-color);
}

.icon {
  flex: none;
  width: 1.25rem;
  height: 1.25rem;
  fill: none;
  stroke: var(--tone-fg);
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

.body {
  flex: 1;
  min-width: 0;
}

.body > :deep(p) {
  margin: 0;
}

.body > :deep(p + p) {
  margin-block-start: var(--tk-space-2, 0.5rem);
}

.title {
  display: block;
  color: var(--tone-fg);
}

.actions {
  flex: none;
  display: flex;
  gap: var(--tk-space-2, 0.5rem);
}

.tone-neutral {
  --tone-bg: var(--tk-tone-neutral-bg);
  --tone-border: var(--tk-tone-neutral-border);
  --tone-fg: var(--light-text-color);
}

.tone-info {
  --tone-bg: var(--tk-tone-info-bg);
  --tone-border: var(--tk-tone-info-border);
  --tone-fg: var(--tk-tone-info-fg);
}

.tone-success {
  --tone-bg: var(--tk-tone-success-bg);
  --tone-border: var(--tk-tone-success-border);
  --tone-fg: var(--tk-tone-success-fg);
}

.tone-warning {
  --tone-bg: var(--tk-tone-warning-bg);
  --tone-border: var(--tk-tone-warning-border);
  --tone-fg: var(--tk-tone-warning-fg);
}

.tone-error {
  --tone-bg: var(--tk-tone-error-bg);
  --tone-border: var(--tk-tone-error-border);
  --tone-fg: var(--tk-tone-error-fg);
}

@media (max-width: 40rem) {
  .toolkitCallout {
    flex-wrap: wrap;
  }

  .actions {
    flex-basis: 100%;
  }
}
</style>
