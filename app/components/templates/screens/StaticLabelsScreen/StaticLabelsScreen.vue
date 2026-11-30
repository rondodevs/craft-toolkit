<script setup lang="ts">
import type { StaticLabel } from '~/components/organisms/StaticLabelRow/StaticLabelRow.vue'
import { labels } from './labels'

interface StaticLabelsSite {
  siteHandle: string
  siteName: string
  latestStaticLabelsUpdate: string | null
  labels: StaticLabel[]
}

export interface StaticLabelsScreenProps {
  sites: StaticLabelsSite[]
}

const props = defineProps<StaticLabelsScreenProps>()

const emit = defineEmits<{
  saved: [props: StaticLabelsScreenProps]
}>()

type Row = StaticLabel & { uid: number }

let uid = 0

const form = useForm(() => Object.fromEntries(props.sites.map(site => [
  site.siteHandle,
  site.labels.map(label => ({ ...label, uid: ++uid })),
])) as Record<string, Row[]>)

const missingCounts = computed(() => Object.fromEntries(Object.entries(form.value).map(([handle, rows]) => [
  handle,
  rows.filter(isMissing).length,
])))
const tabs = computed(() => props.sites.map((site) => {
  const count = missingCounts.value[site.siteHandle] ?? 0
  return { id: site.siteHandle, label: count ? `${site.siteName} (${count})` : site.siteName }
}))
const active = ref(props.sites[0]?.siteHandle ?? '')
const site = computed(() => props.sites.find(s => s.siteHandle === active.value))
const search = reactive<Record<string, string>>({})
const activeLabels = computed(() => form.value[active.value] ?? [])
const onlyMissing = ref(false)
const rows = computed(() => activeLabels.value.filter(row => (!onlyMissing.value || isMissing(row)) && matches(row, search[active.value])))
const { page, total, pageItems, pageSize } = useListPagination(rows)
watch([active, () => search[active.value], onlyMissing], () => {
  page.value = 1
}, { flush: 'sync' })
const editing = ref<{ handle: string, original?: Row, draft: StaticLabel }>()
const editError = ref('')
const payload = computed(() => Object.fromEntries(Object.entries(form.value).map(([handle, rows]) => [
  handle,
  rows.map(({ key, mode, singleValue, zeroValue, manyValue, translationPending }) => ({ key, mode, singleValue, zeroValue, manyValue, translationPending: !!translationPending })),
])))
const initialPayload = computed(() => Object.fromEntries(props.sites.map(site => [
  site.siteHandle,
  site.labels.map(({ key, mode, singleValue, zeroValue, manyValue, translationPending }) => ({ key, mode, singleValue, zeroValue, manyValue, translationPending: !!translationPending })),
])))
const changed = computed(() => JSON.stringify(payload.value) !== JSON.stringify(initialPayload.value))
const saveError = ref('')

function edit(row?: Row) {
  editError.value = ''
  editing.value = {
    handle: active.value,
    original: row,
    draft: row ? { ...row } : { key: '', mode: 'single', singleValue: '', zeroValue: '', manyValue: '' },
  }
}

function applyEdit() {
  if (!editing.value)
    return

  const { handle, original, draft } = editing.value
  const key = draft.key.replace(/\s+/g, '')
  if (!key) {
    editError.value = labels.missingKey
    return
  }

  const renaming = original && key !== original.key
  const sites = renaming ? props.sites : props.sites.filter(site => site.siteHandle === handle)
  const conflict = sites.find(site => form.value[site.siteHandle]?.some(row => row !== original && row.key === key))
  if (conflict) {
    editError.value = labels.keyConflict(key, conflict.siteName)
    return
  }

  if (original) {
    const previousKey = original.key
    Object.assign(original, draft, { key, translationPending: false })
    if (renaming) {
      for (const site of sites) {
        const translation = form.value[site.siteHandle]?.find(row => row.key === previousKey)
        if (translation)
          translation.key = key
      }
    }
  }
  else {
    form.value[handle]?.push({ ...draft, key, uid: ++uid })
  }

  search[handle] = ''
  const index = rows.value.findIndex(row => row.key === key)
  if (index >= 0)
    page.value = Math.floor(index / pageSize) + 1

  saveError.value = ''
  editing.value = undefined
}

function isMissing(row: StaticLabel) {
  return !!row.translationPending || !row.singleValue.trim() || (row.mode === 'plural' && !row.manyValue.trim())
}

function matches(row: Row, term = '') {
  const query = term.trim().toLowerCase()

  return query === '' || [row.key, row.singleValue, row.zeroValue, row.manyValue].some(text => text.toLowerCase().includes(query))
}

function remove(handle: string, row: Row) {
  const otherSites = props.sites.filter(site => site.siteHandle !== handle
    && form.value[site.siteHandle]?.some(candidate => candidate.key === row.key))
  // eslint-disable-next-line no-alert
  if (!window.confirm(otherSites.length ? labels.removeFromAllSites(row.key) : labels.removeKey(row.key)))
    return

  form.value[handle] = form.value[handle]!.filter(other => other !== row)
  if (row.key) {
    for (const site of otherSites)
      form.value[site.siteHandle] = form.value[site.siteHandle]!.filter(other => other.key !== row.key)
  }
  editing.value = undefined
}

const { save, saving } = useScreenSave<StaticLabelsScreenProps>('toolkit/static-labels/save', p => emit('saved', p))

function submit() {
  saveError.value = ''
  for (const [handle, rows] of Object.entries(payload.value)) {
    const keys = new Set<string>()
    for (const row of rows) {
      if (!row.key || keys.has(row.key)) {
        active.value = handle
        search[handle] = ''
        saveError.value = row.key ? labels.duplicateKey(row.key) : labels.missingKey
        return
      }

      keys.add(row.key)
    }
  }

  save({ labels: payload.value })
}
</script>

<template>
  <section v-if="site" class="staticLabelsScreen toolkitStack">
    <div class="toolbar">
      <TabGroup v-if="sites.length > 1" v-model="active" :tabs :label="labels.sites" panels="tk-sl" />
      <div class="actions">
        <StatusLine v-if="changed" :message="labels.unsaved" tone="warning" />
        <Btn aria-haspopup="dialog" add :variant="changed ? 'default' : 'submit'" :disabled="saving" @click="edit()">
          {{ labels.addLabel }}
        </Btn>
        <Btn v-if="changed" variant="submit" :loading="saving" @click="submit">
          {{ labels.save }}
        </Btn>
      </div>
    </div>

    <Callout v-if="saveError" tone="error" live>
      {{ saveError }}
    </Callout>
    <!-- One list for every site: the tabs only switch what it shows -->
    <div
      :id="sites.length > 1 ? `tk-sl-panel-${active}` : undefined"
      class="toolkitStack"
      :role="sites.length > 1 ? 'tabpanel' : undefined"
      :aria-labelledby="sites.length > 1 ? `tk-sl-tab-${active}` : undefined"
    >
      <div v-if="activeLabels.length" class="searchBar">
        <input v-model="search[active]" type="search" class="text search" :placeholder="labels.searchPlaceholder" :aria-label="labels.searchLabel">
        <Checkbox v-model="onlyMissing" :label="labels.onlyMissing(missingCounts[active] ?? 0)" />
      </div>

      <div v-if="rows.length" class="labelsTable toolkitTableRegion">
        <div class="columnHeadings" aria-hidden="true">
          <span>{{ labels.key }}</span>
          <span>{{ labels.text }}</span>
          <span />
        </div>
        <ul class="labelList">
          <li v-for="row in pageItems" :key="row.uid" class="labelItem">
            <div class="labelIdentity">
              <code class="labelKey">{{ row.key }}</code>
              <Badge v-if="isMissing(row)" tone="warning">
                {{ labels.needsTranslation }}
              </Badge>
            </div>
            <dl v-if="row.mode === 'plural'" class="variantList">
              <div v-for="variant in [{ name: labels.zero, value: row.zeroValue }, { name: labels.one, value: row.singleValue }, { name: labels.many, value: row.manyValue }]" :key="variant.name">
                <dt>{{ variant.name }}</dt>
                <dd :class="{ light: !variant.value }">
                  {{ variant.value || labels.emptyText }}
                </dd>
              </div>
            </dl>
            <p v-else class="labelValue" :class="{ light: !row.singleValue }">
              {{ row.singleValue || labels.emptyText }}
            </p>
            <Btn aria-haspopup="dialog" class="editButton" :aria-label="labels.editKey(row.key)" :disabled="saving" @click="edit(row)">
              {{ labels.edit }}
            </Btn>
          </li>
        </ul>
      </div>
      <Callout v-else :tone="onlyMissing && !search[active] && activeLabels.length ? 'success' : 'neutral'">
        <p>{{ !activeLabels.length ? labels.empty : onlyMissing && !search[active] ? labels.noneMissing : labels.noMatches }}</p>
        <template v-if="search[active]" #actions>
          <Btn small @click="search[active] = ''">
            {{ labels.clearSearch }}
          </Btn>
        </template>
      </Callout>
      <ListPagination v-model="page" :total :page-size="pageSize" :label="t('Label pages')" />
    </div>

    <Modal :model-value="!!editing" :title="editing?.original ? labels.editLabel : labels.addLabel" narrow @update:model-value="editing = undefined">
      <form v-if="editing" @submit.prevent="applyEdit">
        <p v-if="editing.original?.translationPending" class="light">
          {{ labels.copiedTranslation }}
        </p>
        <StaticLabelRow v-model="editing.draft" />
        <Callout v-if="editError" tone="error" live>
          {{ editError }}
        </Callout>
        <div class="buttons toolkitActionBar dialogActions">
          <Btn v-if="editing.original" variant="tertiary" @click="remove(editing.handle, editing.original)">
            {{ labels.delete }}
          </Btn>
          <Btn type="submit" variant="submit">
            {{ labels.apply }}
          </Btn>
        </div>
      </form>
    </Modal>
  </section>
  <p v-else class="light">
    {{ labels.noSites }}
  </p>
</template>

<style scoped>
.toolbar,
.searchBar,
.actions,
.dialogActions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-3);
}

.actions {
  margin-inline-start: auto;
}

.labelIdentity {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-1) var(--tk-space-2);
  min-width: 0;
}

.search {
  width: min(100%, 26rem);
}

.labelsTable {
  container-type: inline-size;
}

.labelList,
.labelValue,
.variantList,
.variantList dd {
  margin: 0;
  padding: 0;
}

.labelItem,
.columnHeadings {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2fr) 4.5rem;
  align-items: start;
  gap: var(--tk-space-3) var(--tk-space-4);
  padding: var(--tk-space-3);
  border-block-end: 1px solid var(--hairline-color);
}

.columnHeadings {
  background: var(--gray-100, #eef2f6);
  border-radius: var(--radius-md, 6px) var(--radius-md, 6px) 0 0;
  font-weight: 600;
}

.labelKey {
  justify-self: start;
  max-width: 100%;
  text-align: start;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.editButton {
  justify-self: end;
}

.labelValue,
.variantList dd {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.variantList {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--tk-space-2);
}

.variantList dt {
  color: var(--light-text-color);
  font-size: 0.85em;
  font-weight: 600;
}

.dialogActions {
  justify-content: space-between;
  margin-block-start: 0;
}

.dialogActions > [type='submit'] {
  margin-inline-start: auto;
}

@container (max-width: 620px) {
  .columnHeadings {
    display: none;
  }

  .labelItem {
    grid-template-columns: minmax(0, 1fr) auto;
  }

  .labelValue,
  .variantList {
    grid-column: 1 / -1;
    grid-row: 2;
  }
}
</style>
