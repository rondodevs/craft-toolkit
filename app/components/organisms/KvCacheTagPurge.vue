<script setup lang="ts">
const explorer = useKvCacheExplorer()

const options = computed(() => explorer.tags.value.map(tag => ({ id: tag })))
const { run, pending, status } = useAsyncAction('toolkit/kv-cache/purge-tags', { pending: t('purging…') })

async function purge() {
  const tags = [...explorer.selectedTags.value]

  if (!tags.length) {
    status.value = { message: t('Pick or type at least one tag.'), error: true }
    return
  }

  const result = await run({ tags })

  if (result?.ok) {
    status.value = { message: t('purged'), error: false, tone: 'success' }
    explorer.removeRows(item => [...collectTags(item)].some(tag => tags.includes(tag)))
    explorer.selectedTags.value = []
  }
}
</script>

<template>
  <ScreenSection
    :title="t('Purge by tags')"
    :description="t('Pick the tags found by the last check, or type any tag and press Enter. Every cached entry with one of the tags is removed.')"
  >
    <div v-if="explorer.selectedTags.value.length" class=":uno: mb-2 flex flex-wrap gap-2">
      <Chip
        v-for="tag in explorer.selectedTags.value"
        :key="tag"
        :label="tag"
        removable
        @remove="explorer.toggleTag(tag)"
      />
    </div>

    <Combobox
      v-model="explorer.selectedTags.value"
      :options
      :text="option => option.id"
      :placeholder="t('Search cache tags…')"
      allow-custom
      @custom="explorer.addTag"
    >
      <template #empty="{ query }">
        <span class=":uno: italic">
          {{ query.trim()
            ? t('No matching tags. Press Enter to use “{query}” as a custom tag.', { query })
            : t('No cache tags discovered yet. Run a connection check, or type a tag and press Enter.') }}
        </span>
      </template>
      <template #option="{ option }">
        <span class=":uno: text-3">{{ option.id }}</span>
        <span v-if="explorer.selectedTags.value.includes(option.id)">✓</span>
      </template>
    </Combobox>

    <div class="buttons toolkitActionBar">
      <Btn variant="submit" :loading="pending" :disabled="!explorer.selectedTags.value.length" @click="purge">
        {{ tc(explorer.selectedTags.value.length, 'Purge tag', 'Purge {count} tags') }}
      </Btn>
      <StatusLine v-if="status.tone" :message="status.message" :error="status.error" :tone="status.tone" />
    </div>
  </ScreenSection>
</template>
