<script setup lang="ts">
const explorer = useKvCacheExplorer()

const sections = computed(() => {
  const details = explorer.details.value

  if (!details)
    return []

  const keys = Object.keys(details).filter(key => key !== 'status' && key !== 'total')

  return keys.length ? keys : Object.keys(details)
})

const showRaw = ref(false)
const { copy, copied } = useClipboard({ copiedDuring: 1500 })
</script>

<template>
  <ScreenSection
    title="Cache Explorer"
    description="The entries the frontend has in its cache right now, loaded with this page."
  >
    <template #actions>
      <Btn :loading="explorer.loading.value" @click="explorer.refresh()">
        Refresh
      </Btn>
    </template>

    <div class=":uno: mb-3 flex flex-wrap gap-2 items-center">
      <label for="tk-kv-filter" class="visually-hidden">Filter the entries</label>
      <input
        id="tk-kv-filter"
        v-model="explorer.filter.value"
        type="search"
        class=":uno: text flex-[1_1_auto] max-w-80"
        placeholder="Filter keys, titles, URLs, tags…"
      >
      <Btn aria-haspopup="dialog" small :disabled="!explorer.details.value" @click="showRaw = true">
        View raw JSON
      </Btn>
      <Btn small :disabled="!explorer.details.value" @click="copy(JSON.stringify(explorer.details.value, null, 2))">
        {{ copied ? 'Copied!' : 'Copy JSON' }}
      </Btn>
    </div>

    <div>
      <Disclosure v-if="explorer.loading.value" :open="true" label="rows" badge="loading…">
        <Skeleton />
      </Disclosure>
      <Callout v-else-if="!explorer.details.value" :tone="explorer.status.value.error ? 'error' : 'neutral'">
        {{ explorer.status.value.error ? `${explorer.status.value.message} Check the Frontend URL and token in Settings.` : 'The frontend returned no cache data.' }}
      </Callout>
      <Callout v-else-if="!sections.length" tone="neutral">
        The frontend returned no cache data.
      </Callout>
      <template v-else>
        <KvCacheSection
          v-for="key in sections"
          :key
          :name="key"
          :value="explorer.details.value[key]!"
          :siblings="sections.length"
        />
      </template>
    </div>
  </ScreenSection>

  <JsonModal v-model="showRaw" title="Raw JSON" :value="explorer.details.value" />
</template>
