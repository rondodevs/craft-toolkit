<script setup lang="ts">
interface KvCacheTagChipProps {
  tag: string
}

defineProps<KvCacheTagChipProps>()

const explorer = useKvCacheExplorer()
</script>

<template>
  <Chip
    :label="tag"
    toggle
    :selected="explorer.selectedTags.value.includes(tag)"
    :title="explorer.selectedTags.value.includes(tag) ? t('Remove from the purge picker') : t('Add to the purge picker on the “Purge Cache” tab')"
    @click="explorer.toggleTag(tag)"
  />
</template>
