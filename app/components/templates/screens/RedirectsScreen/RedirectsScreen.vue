<script setup lang="ts">
import { labels } from './labels'

interface Redirect {
  id: number
  siteId: number | null
  sourceUri: string
  destination: string
  statusCode: number
  sortOrder: number
  origin: string
  hits: number
  lastHit: string | null
  dateCreated: string
  pattern: boolean
}

export interface RedirectsScreenProps {
  redirects: Redirect[]
  sites: { id: number, name: string, handle: string }[]
  exportUrl: string
  automaticSettings: { enabled: boolean, editable: boolean } | null
}

const props = defineProps<RedirectsScreenProps>()

const emit = defineEmits<{
  saved: [props: RedirectsScreenProps]
}>()

const statuses = [
  { label: labels.permanent301, value: 301 },
  { label: labels.temporary302, value: 302 },
  { label: labels.temporary307, value: 307 },
  { label: labels.permanent308, value: 308 },
]
const statusLabels: Record<number, string> = {
  301: labels.permanent,
  302: labels.temporary,
  307: labels.temporary,
  308: labels.permanent,
}
const siteOptions = computed(() => [{ label: labels.allSites, value: '' }, ...props.sites.map(site => ({ label: site.name, value: site.id }))])
const siteName = (id: number | null) => id === null ? labels.allSites : props.sites.find(site => site.id === id)?.name ?? `#${id}`

const search = ref('')
const searchTerm = computed(() => search.value.trim().toLowerCase())
const visible = computed(() => searchTerm.value
  ? props.redirects.filter(redirect => [redirect.sourceUri, redirect.destination]
      .some(url => url.toLowerCase().includes(searchTerm.value)))
  : props.redirects)
const { page, total, start, pageItems, pageSize } = useListPagination(visible)
watch(searchTerm, () => {
  page.value = 1
})

// Add and edit, in a modal
const editing = ref<{ id: number | null, sourceUri: string, destination: string, statusCode: number, siteId: number | '' } | null>(null)

function edit(redirect?: Redirect) {
  editing.value = redirect
    ? { id: redirect.id, sourceUri: redirect.sourceUri, destination: redirect.destination, statusCode: redirect.statusCode, siteId: redirect.siteId ?? '' }
    : { id: null, sourceUri: '', destination: '', statusCode: 301, siteId: '' }
}

onMounted(() => {
  const id = Number(new URLSearchParams(window.location.search).get('redirect'))
  const redirect = id > 0 ? props.redirects.find(rule => rule.id === id) : undefined
  if (redirect) {
    page.value = Math.floor(props.redirects.indexOf(redirect) / pageSize) + 1
    edit(redirect)
  }
})

const { save, saving } = useScreenSave<RedirectsScreenProps>('toolkit/redirects/save', (p) => {
  editing.value = null
  emit('saved', p)
})

interface RuleWarning {
  id: number
  site: string
}

const warnings = ref<RuleWarning[]>([])

async function submit() {
  const { id, ...redirect } = editing.value!
  const response = await save({ id, redirect })
  if (response?.ok)
    warnings.value = (response.data as { warnings?: RuleWarning[] }).warnings ?? []
}

const { save: deleteRedirects, saving: deleting } = useScreenSave<RedirectsScreenProps>('toolkit/redirects/delete', (p) => {
  editing.value = null
  emit('saved', p)
})

function confirmRemove(id: number) {
  const redirect = props.redirects.find(rule => rule.id === id)
  if (!redirect)
    return

  // eslint-disable-next-line no-alert
  if (window.confirm(labels.removeConfirmation(redirect.sourceUri)))
    deleteRedirects({ ids: [id] })
}

// Order matters: the first matching redirect wins
const { save: saveOrder, saving: reordering } = useScreenSave<RedirectsScreenProps>('toolkit/redirects/reorder', p => emit('saved', p))

function move(index: number, by: -1 | 1) {
  const ids = props.redirects.map(r => r.id)
  const [id] = ids.splice(index, 1)
  ids.splice(index + by, 0, id!)
  saveOrder({ ids })
}

// Which redirect a URL gets, as the frontend would ask
const testOpen = ref(false)
const testUrl = ref('')
const testSiteId = ref<number | ''>('')
interface RedirectTrace {
  steps: { id: number, from: string, to: string, type: number }[]
  url: string
  destination: string
  stop: 'complete' | 'external' | 'loop' | 'limit'
}

const { run: runTest, pending: testing, result: tested } = useAsyncAction<RedirectTrace>('toolkit/redirects/test')
const testedInput = ref<{ url: string, siteId: number | '' }>()
const currentTest = computed(() => testedInput.value?.url === testUrl.value && testedInput.value?.siteId === testSiteId.value
  ? tested.value
  : undefined)

function submitTest() {
  if (testing.value)
    return

  const input = { url: testUrl.value, siteId: testSiteId.value }
  testedInput.value = input
  tested.value = undefined
  void runTest(input)
}

const importOpen = ref(false)
const csv = ref('')
const { save: importCsv, saving: importing } = useScreenSave<RedirectsScreenProps>('toolkit/redirects/import', (p) => {
  importOpen.value = false
  csv.value = ''
  emit('saved', p)
})

interface ImportReview {
  review: string
  added: number
  skipped: number
  rows: { line: number, source: string, destination: string, status: string, site: string, reason: string | null }[]
}

const previewImport = useAsyncAction<ImportReview>('toolkit/redirects/preview-import')
const review = shallowRef<ImportReview>()
const reviewError = ref('')
const { page: reviewPage, pageItems: reviewRows, total: reviewTotal, pageSize: reviewPageSize } = useListPagination(() => review.value?.rows ?? [])
watch(csv, () => {
  review.value = undefined
  reviewError.value = ''
  reviewPage.value = 1
}, { flush: 'sync' })

async function reviewCsv() {
  const source = csv.value
  review.value = undefined
  reviewError.value = ''
  const response = await previewImport.run({ csv: source })
  if (!response || source !== csv.value)
    return

  if (response.ok)
    review.value = response.data
  else
    reviewError.value = response.message
}

async function applyImport() {
  if (!review.value?.added)
    return

  const response = await importCsv({ csv: csv.value, review: review.value.review })
  if (response && !response.ok) {
    review.value = undefined
    reviewError.value = response.message
  }
}

const settingsOpen = ref(false)
const automatic = ref(false)

function openSettings() {
  automatic.value = props.automaticSettings?.enabled ?? false
  settingsOpen.value = true
}

const { save: saveSettings, saving: savingSettings } = useScreenSave<RedirectsScreenProps>('toolkit/redirects/settings', (updated) => {
  settingsOpen.value = false
  emit('saved', updated)
})

async function readFile(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]

  if (!file)
    return
  if (file.size > 1024 * 1024) {
    csv.value = ''
    reviewError.value = labels.csvTooLarge
    return
  }

  csv.value = await file.text()
}
</script>

<template>
  <div class="redirectsScreen toolkitStack">
    <Callout v-if="warnings.length" tone="warning" live>
      <p>{{ labels.precedenceNotice }}</p>
      <ul class="ruleWarnings">
        <li v-for="warning in warnings" :key="warning.site">
          {{ warning.site }} · <a :href="`?redirect=${warning.id}`">{{ labels.inspectEarlierRule }}</a>
        </li>
      </ul>
      <template #actions>
        <Btn small @click="warnings = []">
          {{ labels.dismiss }}
        </Btn>
      </template>
    </Callout>
    <div v-if="redirects.length" class="toolbar">
      <input
        v-model="search"
        type="search"
        class="text search"
        :placeholder="labels.searchPlaceholder"
        :aria-label="labels.searchLabel"
      >
      <div class="listButtons">
        <Btn aria-haspopup="dialog" @click="testOpen = true">
          {{ labels.testUrl }}
        </Btn>
        <Btn aria-haspopup="dialog" @click="importOpen = true">
          {{ labels.importCsv }}
        </Btn>
        <Btn :href="exportUrl">
          {{ labels.exportCsv }}
        </Btn>
        <Btn v-if="automaticSettings" aria-haspopup="dialog" @click="openSettings">
          {{ labels.settings }}
        </Btn>
        <Btn aria-haspopup="dialog" variant="submit" add @click="edit()">
          {{ labels.newRedirect }}
        </Btn>
      </div>
    </div>
    <template v-if="visible.length">
      <div class="toolkitTableRegion">
        <table class="redirectRules data fullwidth" role="table" :aria-label="labels.rules">
          <thead role="rowgroup">
            <tr role="row">
              <th role="columnheader" scope="col">
                {{ labels.route }}
              </th>
              <th role="columnheader" scope="col">
                {{ labels.status }}
              </th>
              <th role="columnheader" scope="col">
                {{ labels.site }}
              </th>
              <th role="columnheader" scope="col">
                {{ labels.hits }}
              </th>
              <th role="columnheader" scope="col" class="ruleActions">
                {{ labels.actions }}
              </th>
            </tr>
          </thead>
          <tbody role="rowgroup">
            <tr v-for="(redirect, index) in pageItems" :key="redirect.id" role="row">
              <td role="cell" class="route">
                <code>{{ redirect.sourceUri }}</code>
                <div class="light destination">
                  <span aria-hidden="true">→</span>
                  <span class="visually-hidden">{{ labels.redirectsTo }}</span>
                  <code>{{ redirect.destination }}</code>
                </div>
                <div v-if="redirect.pattern || redirect.origin === 'auto' || redirect.origin === 'import'" class="tags">
                  <Badge v-if="redirect.pattern">
                    {{ labels.pattern }}
                  </Badge>
                  <Badge v-if="redirect.origin === 'auto'" tone="ok">
                    {{ labels.automatic }}
                  </Badge>
                  <Badge v-if="redirect.origin === 'import'">
                    {{ labels.csvImport }}
                  </Badge>
                </div>
              </td>
              <td role="cell" class="ruleDetail">
                <span class="ruleDetailLabel" aria-hidden="true">{{ labels.status }}</span>
                <strong>{{ redirect.statusCode }}</strong>
                <div v-if="statusLabels[redirect.statusCode]" class="light">
                  {{ statusLabels[redirect.statusCode] }}
                </div>
              </td>
              <td role="cell" class="ruleDetail">
                <span class="ruleDetailLabel" aria-hidden="true">{{ labels.site }}</span>
                {{ siteName(redirect.siteId) }}
              </td>
              <td role="cell" class="ruleDetail">
                <span class="ruleDetailLabel" aria-hidden="true">{{ labels.hits }}</span>
                {{ redirect.hits }}
                <div v-if="redirect.lastHit" class="light">
                  {{ labels.lastHit(redirect.lastHit) }}
                </div>
              </td>
              <td role="cell" class="ruleActions">
                <div class="listButtons">
                  <template v-if="!searchTerm && redirects.length > 1">
                    <Btn :disabled="start + index === 0 || reordering" :aria-label="labels.moveUp(redirect.sourceUri)" @click="move(start + index, -1)">
                      ↑
                    </Btn>
                    <Btn :disabled="start + index === total - 1 || reordering" :aria-label="labels.moveDown(redirect.sourceUri)" @click="move(start + index, 1)">
                      ↓
                    </Btn>
                  </template>
                  <Btn aria-haspopup="dialog" :aria-label="labels.editRule(redirect.sourceUri)" @click="edit(redirect)">
                    {{ labels.edit }}
                  </Btn>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ListPagination v-model="page" :total :page-size="pageSize" :disabled="reordering" :label="t('Redirect pages')" />
    </template>
    <Callout v-else-if="redirects.length" tone="neutral">
      <p>{{ labels.noMatches }}</p>
      <template #actions>
        <Btn small @click="search = ''">
          {{ labels.clearSearch }}
        </Btn>
      </template>
    </Callout>
    <div v-else class="emptyState">
      <h2>{{ labels.empty }}</h2>
      <div class="listButtons">
        <Btn aria-haspopup="dialog" variant="submit" add @click="edit()">
          {{ labels.newRedirect }}
        </Btn>
        <Btn aria-haspopup="dialog" @click="importOpen = true">
          {{ labels.importCsv }}
        </Btn>
        <Btn v-if="automaticSettings" aria-haspopup="dialog" @click="openSettings">
          {{ labels.settings }}
        </Btn>
      </div>
    </div>
  </div>

  <Modal v-model="settingsOpen" :title="labels.settingsTitle" narrow>
    <form v-if="automaticSettings" @submit.prevent="saveSettings({ auto: automatic })">
      <ToggleField
        id="tk-redirects-auto"
        v-model="automatic"
        :label="labels.automaticRedirects"
        :instructions="labels.automaticInstructions"
        :disabled="!automaticSettings.editable || savingSettings"
      />
      <Callout v-if="!automaticSettings.editable" tone="warning">
        {{ labels.settingsReadOnly }}
      </Callout>
      <div v-if="automaticSettings.editable" class="buttons toolkitActionBar">
        <Btn type="submit" variant="submit" :loading="savingSettings">
          {{ labels.save }}
        </Btn>
      </div>
    </form>
  </Modal>

  <Modal v-model="testOpen" :title="labels.testUrl" narrow>
    <form @submit.prevent="submitTest">
      <TextInput v-model="testUrl" data-modal-focus required :placeholder="labels.testPlaceholder" :aria-label="labels.testLabel" :disabled="testing" />
      <Field v-if="sites.length > 1" id="tk-redirect-test-site" :label="labels.site">
        <SelectInput id="tk-redirect-test-site" v-model="testSiteId" :disabled="testing" :options="[{ label: labels.primarySite, value: '' }, ...sites.map(site => ({ label: site.name, value: site.id }))]" fullwidth />
      </Field>
      <div class="testActions">
        <Btn type="submit" variant="submit" :loading="testing">
          {{ labels.test }}
        </Btn>
      </div>
    </form>
    <div v-if="currentTest?.ok" class="testResult" role="status">
      <template v-if="currentTest.data.steps.length">
        <p v-if="currentTest.data.steps.length > 1" class="light">
          {{ labels.traceSiteHint }}
        </p>
        <ol class="traceSteps">
          <li v-for="(step, index) in currentTest.data.steps" :key="index">
            <code>{{ step.from }}</code>
            <span>→ <strong>{{ step.type }}</strong></span>
            <code>{{ step.to }}</code>
          </li>
        </ol>
        <Callout v-if="currentTest.data.stop === 'loop' || currentTest.data.stop === 'limit'" tone="warning">
          {{ currentTest.data.stop === 'loop' ? labels.redirectLoop : labels.redirectLimit }}
        </Callout>
        <p v-else>
          {{ currentTest.data.stop === 'external' ? labels.externalDestination : labels.finalDestination }} <code>{{ currentTest.data.destination }}</code>
        </p>
      </template>
      <p v-else>
        {{ labels.noRedirect(currentTest.data.url) }}
      </p>
    </div>
    <Callout v-else-if="currentTest" class="testResult" tone="error" live>
      {{ currentTest.message }}
    </Callout>
  </Modal>

  <Modal :model-value="!!editing" :title="editing?.id ? labels.editRedirect : labels.newRedirect" narrow @update:model-value="editing = null">
    <form v-if="editing" @submit.prevent="submit">
      <Field id="tk-redirect-source" :label="labels.source">
        <TextInput id="tk-redirect-source" v-model="editing.sourceUri" data-modal-focus required code placeholder="/old-page" />
      </Field>
      <Field id="tk-redirect-destination" :label="labels.destination" :instructions="labels.destinationInstructions">
        <TextInput id="tk-redirect-destination" v-model="editing.destination" required code placeholder="/new-page" />
      </Field>
      <div class="settingsFields">
        <Field id="tk-redirect-status" :label="labels.status">
          <SelectInput id="tk-redirect-status" v-model="editing.statusCode" :options="statuses" fullwidth />
        </Field>
        <Field v-if="sites.length > 1" id="tk-redirect-site" :label="labels.site">
          <SelectInput id="tk-redirect-site" v-model="editing.siteId" :options="siteOptions" fullwidth />
        </Field>
      </div>
      <div class="buttons toolkitActionBar redirectEditActions">
        <Btn
          v-if="editing.id !== null"
          class="removeRule"
          variant="tertiary"
          :disabled="saving || deleting"
          @click="confirmRemove(editing.id)"
        >
          {{ labels.delete }}
        </Btn>
        <Btn type="submit" variant="submit" :loading="saving" :disabled="deleting">
          {{ labels.save }}
        </Btn>
      </div>
    </form>
  </Modal>

  <Modal v-model="importOpen" :title="labels.importTitle">
    <p class="light">
      {{ labels.importInstructions }}
    </p>
    <div class="field">
      <input type="file" accept=".csv,text/csv" :aria-label="labels.chooseFile" @change="readFile">
    </div>
    <TextArea v-model="csv" :rows="5" code placeholder="old-page,new-page,301,en" :aria-label="labels.csvContents" :disabled="importing" />
    <Callout v-if="reviewError" tone="error" live>
      {{ reviewError }}
    </Callout>
    <div v-if="review" class="importReview">
      <p role="status">
        {{ labels.reviewSummary(review.added, review.skipped) }}
      </p>
      <div v-if="review.rows.length" class="toolkitTableRegion">
        <table class="data fullwidth">
          <thead>
            <tr>
              <th scope="col">
                {{ labels.csvRow }}
              </th><th scope="col">
                {{ labels.route }}
              </th><th scope="col">
                {{ labels.status }}
              </th><th scope="col">
                {{ labels.site }}
              </th><th scope="col">
                {{ labels.reviewResult }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in reviewRows" :key="row.line">
              <td>{{ row.line }}</td>
              <td>
                <code v-if="row.source">{{ row.source }}</code><span v-else class="light">{{ labels.noSource }}</span><div v-if="row.destination" class="light">
                  <code>{{ row.destination }}</code>
                </div>
              </td>
              <td>{{ row.status }}</td>
              <td>{{ row.site || labels.allSites }}</td>
              <td>{{ row.reason || labels.readyToImport }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <ListPagination v-model="reviewPage" :total="reviewTotal" :page-size="reviewPageSize" :label="t('CSV preview pages')" />
    </div>
    <div class="buttons toolkitActionBar">
      <Btn v-if="review?.added" variant="submit" :loading="importing" @click="applyImport">
        {{ labels.import }}
      </Btn>
      <Btn v-else variant="submit" :loading="previewImport.pending.value" :disabled="!csv.trim()" @click="reviewCsv">
        {{ labels.previewImport }}
      </Btn>
    </div>
  </Modal>
</template>

<style scoped>
.removeRule {
  margin-inline-end: auto;
  color: var(--error-color, #a62828);
}

.ruleWarnings {
  margin: var(--tk-space-1) 0 0;
  padding-inline-start: var(--tk-space-5);
  list-style: disc;
}

.traceSteps {
  margin: 0;
  padding-inline-start: var(--tk-space-5);
}

.traceSteps li {
  margin-block-end: var(--tk-space-2);
}

.traceSteps span {
  margin-inline: var(--tk-space-2);
}

.testResult code,
.importReview code {
  overflow-wrap: anywhere;
}

.toolbar,
.listButtons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-2);
}

.search {
  flex: 1 1 14rem;
  max-width: 26rem;
  min-width: 0;
}

.toolbar {
  justify-content: space-between;
}

.testActions {
  justify-self: end;
}

.redirectsScreen {
  container: redirectList / inline-size;
}

.ruleDetailLabel {
  display: none;
}

.redirectsScreen .ruleActions {
  width: 1%;
  text-align: end;
  white-space: nowrap;
}

.ruleActions .listButtons {
  flex-wrap: nowrap;
  justify-content: flex-end;
}

.route {
  min-width: 12rem;
  overflow-wrap: anywhere;
}

.destination,
.tags {
  display: flex;
  align-items: baseline;
  gap: var(--tk-space-2);
  margin-block-start: var(--tk-space-1);
}

.emptyState {
  padding: var(--tk-space-6) var(--tk-space-4);
  text-align: center;
}

.emptyState h2 {
  margin-block: 0 var(--tk-space-4);
}

.emptyState .listButtons {
  justify-content: center;
}

.testResult {
  overflow-wrap: anywhere;
}

.settingsFields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
  align-items: start;
  gap: var(--tk-space-3);
}

@container redirectList (max-width: 42rem) {
  .redirectRules,
  .redirectRules tbody {
    display: block;
  }

  .redirectRules thead {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
  }

  .redirectRules tbody tr {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--tk-space-3);
    padding: var(--tk-space-4) 0;
    border-block-end: 1px solid var(--hairline-color);
  }

  .redirectRules.data tbody td {
    display: block;
    max-width: none;
    padding: 0;
    border: 0;
    overflow-wrap: anywhere;
  }

  .redirectRules .route,
  .redirectRules .ruleActions {
    grid-column: 1 / -1;
    width: auto;
    min-width: 0;
  }

  .redirectRules .ruleActions .listButtons {
    flex-wrap: wrap;
    justify-content: flex-start;
  }

  .ruleDetailLabel {
    display: block;
    margin-block-end: var(--tk-space-hair);
    color: var(--light-text-color);
    font-size: 0.8125rem;
    font-weight: 600;
  }

  .tags {
    flex-wrap: wrap;
  }
}
</style>
