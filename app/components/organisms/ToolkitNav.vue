<script setup lang="ts">
export interface NavItem {
  id: string
  label: string
  url: string
  iconSvg: string | null
}

export interface ToolkitNavProps {
  items: NavItem[]
  active: string
}

defineProps<ToolkitNavProps>()
</script>

<template>
  <nav class="toolkitNav toolkitTabs" :aria-label="t('Toolkit sections')">
    <a
      v-for="item in items"
      :key="item.id"
      :href="item.url"
      class="toolkitTab"
      :aria-current="item.id === active ? 'page' : undefined"
    >
      <RawIcon :svg="item.iconSvg" class="icon" />
      <span>{{ item.label }}</span>
    </a>
  </nav>
</template>

<style scoped>
.toolkitNav {
  margin-block-end: var(--tk-space-5);
}

.icon {
  width: 0.875rem;
  height: 0.875rem;
}
</style>
