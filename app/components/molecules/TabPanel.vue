<script setup lang="ts">
// The content of one tab of a TabGroup with the same `panels` prefix. It stays in the page
// when hidden (v-show), so a form keeps what was typed while another tab is open.
interface TabPanelProps {
  panels: string
  id: string
  active: string
}

defineProps<TabPanelProps>()
</script>

<template>
  <div
    v-show="id === active"
    :id="`${panels}-panel-${id}`"
    class="toolkitTabPanel"
    role="tabpanel"
    :aria-labelledby="`${panels}-tab-${id}`"
    tabindex="0"
  >
    <slot />
  </div>
</template>

<style scoped>
.toolkitTabPanel {
  border-radius: var(--tk-radius, 5px);
}

.toolkitTabPanel:focus:not(:focus-visible) {
  outline: none;
}
</style>
