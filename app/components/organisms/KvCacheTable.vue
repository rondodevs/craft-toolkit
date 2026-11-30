<script setup lang="ts">
import type { Json } from '~/utils/kvCache'

interface KvCacheTableProps {
  items: Json[]
}

const props = defineProps<KvCacheTableProps>()

const TAGS_INLINE = 3

const explorer = useKvCacheExplorer()

const rows = computed(() => props.items.map(item => ({
  item,
  key: entryKey(item),
  info: entryInfo(item),
  tags: [...collectTags(item)],
  search: JSON.stringify(item).toLowerCase(),
})))

const visible = computed(() => {
  const term = explorer.filter.value.trim().toLowerCase()

  return rows.value.filter(row => term === '' || row.search.includes(term))
})

const { page, total, pageItems, pageSize } = useListPagination(visible)
watch(explorer.filter, () => {
  page.value = 1
})

const purgeable = computed(() => rows.value.some(row => row.key))
const purging = ref<string | null>(null)
const failed = ref<string | null>(null)

async function purge(key: string, item: Json) {
  purging.value = key
  const result = await action('toolkit/kv-cache/purge-keys', { cacheType: 'data', keys: [key] })
  purging.value = null

  if (result.ok)
    explorer.removeRows(other => other === item)
  else
    failed.value = key
}

const raw = ref<{ title: string, value: Json } | null>(null)
const tagsModal = ref<string[] | null>(null)
</script>

<template>
  <div class=":uno: border border-hairline rounded-sm max-h-90 overflow-auto">
    <table class=":uno: text-3 w-full border-collapse [&_td]:px-2 [&_td]:py-1 [&_th]:px-2 [&_th]:py-1 [&_th]:text-left [&_td]:align-top [&_td]:border-b [&_th]:border-b [&_td]:border-hairline [&_th]:border-hairline [&_th]:bg-gray-050 [&_th]:top-0 [&_th]:sticky">
      <thead>
        <tr>
          <th>{{ t('Key') }}</th>
          <th>{{ t('Title') }}</th>
          <th>{{ t('Entry ID') }}</th>
          <th>{{ t('Cache tags') }}</th>
          <th>{{ t('Actions') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in pageItems" :key="row.key ?? row.search">
          <td class=":uno: text-2.75 font-mono max-w-80 truncate">
            {{ row.key ?? 'none' }}
          </td>
          <td class=":uno: max-w-90 break-words">
            <template v-if="row.info">
              {{ row.info.title }}
              <span v-if="row.info.extraCount" class=":uno: text-2.75 text-light">(+{{ row.info.extraCount }} more)</span>
            </template>
            <span v-else class="light">{{ t('none') }}</span>
          </td>
          <td>{{ row.info?.id ?? '' }}</td>
          <td class=":uno: max-w-90">
            <div v-if="row.tags.length" class=":uno: flex flex-wrap gap-1">
              <KvCacheTagChip v-for="tag in row.tags.slice(0, TAGS_INLINE)" :key="tag" :tag />
              <Chip v-if="row.tags.length > TAGS_INLINE" :label="t('+{count} more', { count: row.tags.length - TAGS_INLINE })" @click="tagsModal = row.tags" />
            </div>
            <span v-else class="light">{{ t('none') }}</span>
          </td>
          <td class=":uno: whitespace-nowrap">
            <div class=":uno: flex gap-1">
              <Btn small @click="raw = { title: t('Raw JSON: {name}', { name: row.key ?? row.info?.title ?? '' }), value: row.item }">
                {{ t('Raw JSON') }}
              </Btn>
              <Btn
                v-if="row.key"
                small
                :loading="purging === row.key"
                :title="t('Purge cache entry: {key}', { key: row.key })"
                @click="purge(row.key, row.item)"
              >
                {{ failed === row.key ? t('Failed') : t('Purge') }}
              </Btn>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
    <Note v-if="!total">
      {{ t('No matching cache entries.') }}
    </Note>
    <Note v-if="!purgeable">
      {{ t('No “key” field found on these entries, so per-row purge is not available here. Use “Purge by tags” instead.') }}
    </Note>
  </div>

  <ListPagination v-model="page" :total :page-size="pageSize" :label="t('Cache entry pages')" />

  <JsonModal v-if="raw" :model-value="true" :title="raw.title" :value="raw.value" @update:model-value="raw = null" />

  <Modal :model-value="!!tagsModal" :title="t('Cache tags ({count})', { count: tagsModal?.length ?? 0 })" @update:model-value="tagsModal = null">
    <p class="light">
      {{ t('Click a tag to add or remove it from the picker on the “Purge Cache” tab.') }}
    </p>
    <div class=":uno: flex flex-wrap gap-1">
      <KvCacheTagChip v-for="tag in tagsModal" :key="tag" :tag />
    </div>
  </Modal>
</template>
