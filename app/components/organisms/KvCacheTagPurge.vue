<script setup lang="ts">
const explorer = useKvCacheExplorer()

const options = computed(() => explorer.tags.value.map(tag => ({ id: tag })))
const { run, pending, status } = useAsyncAction('toolkit/kv-cache/purge-tags', { pending: 'purging…' })

async function purge() {
  const tags = [...explorer.selectedTags.value]

  if (!tags.length) {
    status.value = { message: 'Pick or type at least one tag.', error: true }
    return
  }

  const result = await run({ tags })

  if (result?.ok) {
    status.value = { message: 'purged', error: false }
    explorer.removeRows(item => [...collectTags(item)].some(tag => tags.includes(tag)))
    explorer.selectedTags.value = []
  }
}
</script>

<template>
  <ScreenSection
    title="Purge by tags"
    description="Pick the tags found by the last check, or type any tag and press Enter. Every cached entry with one of the tags is removed."
  >

    <div v-if="explorer.selectedTags.value.length" class=":uno: mb-2 flex flex-wrap gap-1.5">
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
      placeholder="Search cache tags…"
      allow-custom
      @custom="explorer.addTag"
    >
      <template #empty="{ query }">
        <span class=":uno: italic">
          {{ query.trim()
            ? `No matching tags. Press Enter to use "${query}" as a custom tag.`
            : 'No cache tags discovered yet. Run a connection check, or type a tag and press Enter.' }}
        </span>
      </template>
      <template #option="{ option }">
        <span class=":uno: text-3">{{ option.id }}</span>
        <span v-if="explorer.selectedTags.value.includes(option.id)">✓</span>
      </template>
    </Combobox>

    <div class="buttons toolkitActionBar">
      <Btn variant="submit" :loading="pending" :disabled="!explorer.selectedTags.value.length" @click="purge">
        {{ explorer.selectedTags.value.length > 1 ? `Purge ${explorer.selectedTags.value.length} tags` : 'Purge tag' }}
      </Btn>
      <StatusLine v-if="status.message !== 'ready'" :message="status.message" :error="status.error" :tone="status.tone" />
    </div>
  </ScreenSection>
</template>
