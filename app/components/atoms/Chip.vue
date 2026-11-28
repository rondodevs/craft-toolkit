<script setup lang="ts">
interface ChipProps {
  label: string
  selected?: boolean
  toggle?: boolean
  removable?: boolean
  title?: string
}

defineProps<ChipProps>()

const emit = defineEmits<{
  click: []
  remove: []
}>()
</script>

<template>
  <span
    class="toolkitChip"
    :class="{ selected, removable }"
  >
    <button
      v-if="!removable"
      type="button"
      class="chipButton"
      :aria-pressed="toggle ? selected : undefined"
      :title
      @click="emit('click')"
    >{{ label }}</button>
    <span v-else class="chipLabel">{{ label }}</span>
    <slot />
    <button
      v-if="removable"
      type="button"
      class="removeChip"
      :aria-label="`Remove ${label}`"
      @click="emit('remove')"
    >×</button>
  </span>
</template>

<style scoped>
.toolkitChip {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  min-height: 1.75rem;
  max-width: 100%;
  border: 1px solid var(--gray-350, #a2adba);
  border-radius: 999px;
  background: var(--white, #fff);
  color: var(--text-color, #344252);
  font-size: 0.8125rem;
}

.toolkitChip.removable {
  padding-inline-start: 0.625rem;
  flex-wrap: wrap;
}

.toolkitChip.selected {
  border-color: #1559a0;
  background: #e4eefb;
  color: #10477f;
}

.chipButton,
.removeChip {
  border: 0;
  background: transparent;
  color: inherit;
  cursor: pointer;
  font: inherit;
}

.chipButton {
  min-height: 1.75rem;
  padding: 0.125rem 0.625rem;
  border-radius: inherit;
  text-align: start;
  overflow-wrap: anywhere;
}

.removeChip {
  min-width: 1.5rem;
  min-height: 1.5rem;
  border-radius: 999px;
  font-size: 1rem;
}

.chipButton:hover,
.removeChip:hover {
  background: var(--gray-100, #e7edf4);
}

.chipLabel {
  overflow-wrap: anywhere;
}
</style>
