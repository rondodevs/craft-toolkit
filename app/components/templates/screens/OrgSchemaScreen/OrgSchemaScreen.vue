<script setup lang="ts">
import type { OrgSchemaEntry } from '~/components/organisms/OrgSchemaIdentity/OrgSchemaIdentity.vue'
import { hasIncompleteHours } from '~/components/organisms/OpeningHoursRow/validation'
import { labels as identityLabels } from '~/components/organisms/OrgSchemaIdentity/labels'
import { labels } from './labels'

interface OrgSchemaSite {
  siteHandle: string
  siteName: string
  latestOrgSchemaUpdate: string | null
  entry: OrgSchemaEntry
}

export interface OrgSchemaScreenProps {
  types: string[]
  conditionalFields: Record<string, string[]>
  sites: OrgSchemaSite[]
}

const props = defineProps<OrgSchemaScreenProps>()

const emit = defineEmits<{
  saved: [props: OrgSchemaScreenProps]
}>()

const savedEntries = computed(() => Object.fromEntries(props.sites.map(site => [site.siteHandle, site.entry])))
const form = useForm(() => savedEntries.value)
const changedSites = computed(() => props.sites
  .map(site => site.siteHandle)
  .filter(handle => JSON.stringify(form.value[handle]) !== JSON.stringify(savedEntries.value[handle])))
const changed = computed(() => changedSites.value.length > 0)

const tabs = computed(() => props.sites.map(site => ({ id: site.siteHandle, label: site.siteName })))
const active = ref(props.sites[0]?.siteHandle ?? '')
const site = computed(() => props.sites.find(s => s.siteHandle === active.value))
const copyOpen = ref(false)
const copySource = ref('')
const sourceOptions = computed(() => props.sites
  .filter(candidate => candidate.siteHandle !== active.value)
  .map(candidate => ({ label: candidate.siteName, value: candidate.siteHandle })))

function openCopy() {
  copySource.value = sourceOptions.value[0]?.value ?? ''
  copyOpen.value = true
}

function copyFromSite() {
  const source = form.value[copySource.value]
  if (!source || copySource.value === active.value)
    return

  form.value[active.value] = JSON.parse(JSON.stringify(source))
  copyOpen.value = false
}

const hoursIssue = shallowRef<{ handle: string, index: number }>()

const previewOpen = ref(false)
const previewTab = ref('summary')
const previewTabs = [{ id: 'summary', label: labels.summary }, { id: 'json', label: labels.jsonLd }]
const previewEntry = computed(() => form.value[active.value])
const previewNodes = shallowRef<Record<string, unknown>[]>([])
const previewPending = ref(false)
const previewError = ref('')
const previewCode = computed(() => JSON.stringify({ '@context': 'https://schema.org', '@graph': previewNodes.value }, null, 2))
const previewIdentity = computed(() => {
  const node = previewNodes.value[0]
  return {
    type: typeof node?.['@type'] === 'string' ? node['@type'] : '',
    name: typeof node?.name === 'string' ? node.name : '',
    description: typeof node?.description === 'string' ? node.description : '',
    url: typeof node?.url === 'string' ? node.url : '',
    email: typeof node?.email === 'string' ? node.email : '',
    telephone: typeof node?.telephone === 'string' ? node.telephone : '',
  }
})
const previewAddresses = computed(() => previewNodes.value
  .flatMap(node => Array.isArray(node.address) ? node.address as unknown[] : [node.address])
  .map((address) => {
    if (!address || typeof address !== 'object')
      return ''

    const { streetAddress, addressLocality, addressRegion, postalCode, addressCountry } = address as Record<string, unknown>
    return [streetAddress, addressLocality, addressRegion, postalCode, addressCountry]
      .filter(value => typeof value === 'string' && value !== '')
      .join(', ')
  })
  .filter(Boolean))
const { copy, copied, isSupported: clipboardSupported } = useClipboard({ source: previewCode })

async function openPreview() {
  const entry = previewEntry.value
  if (!entry || previewPending.value)
    return

  previewTab.value = 'summary'
  previewError.value = ''
  previewNodes.value = []
  previewOpen.value = true

  if (!entry.name.trim())
    return

  previewPending.value = true
  const { logo, ...draft } = entry
  const result = await action<{ nodes: Record<string, unknown>[] }>('toolkit/org-schema/preview', {
    draft: { ...draft, logoAssetId: logo?.id ?? null },
  })
  previewPending.value = false

  if (result.ok)
    previewNodes.value = result.data.nodes
  else
    previewError.value = result.message || labels.previewFailed
}

const { save, saving } = useScreenSave<OrgSchemaScreenProps>('toolkit/org-schema/save', p => emit('saved', p))

async function revealInvalidField(event: Event) {
  const formElement = event.currentTarget as HTMLFormElement
  const field = formElement.querySelector<HTMLElement>('input:invalid, select:invalid, textarea:invalid')
  const handle = field?.closest<HTMLElement>('[data-site-handle]')?.dataset.siteHandle
  if (event.target !== field || !handle || handle === active.value)
    return

  event.preventDefault()
  active.value = handle
  await nextTick()
  field?.focus()
  if (field instanceof HTMLInputElement)
    field.reportValidity()
}

// The logo travels as its id, as the service stores it
function submit() {
  hoursIssue.value = undefined

  for (const siteHandle of changedSites.value) {
    const entry = form.value[siteHandle]
    if (!entry || !props.conditionalFields.openingHours?.includes(entry.type))
      continue

    const index = entry.addresses.findIndex(address => hasIncompleteHours(address.openingHours))

    if (index !== -1) {
      hoursIssue.value = { handle: siteHandle, index }
      active.value = siteHandle
      return
    }
  }

  save({
    orgSchema: Object.fromEntries(changedSites.value.map((handle) => {
      const { logo, ...entry } = form.value[handle]!
      return [handle, { ...entry, logoAssetId: logo?.id ?? null }]
    })),
  })
}
</script>

<template>
  <form v-if="site" class="orgSchemaScreen" @invalid.capture="revealInvalidField" @submit.prevent="submit">
    <div class="editorBar">
      <div v-if="sites.length > 1 || site.latestOrgSchemaUpdate" class="siteBar">
        <TabGroup v-if="sites.length > 1" v-model="active" :tabs :label="labels.sites" panels="tk-org" />
        <p v-if="site.latestOrgSchemaUpdate" class="light">
          {{ labels.lastSaved(site.latestOrgSchemaUpdate) }}
        </p>
      </div>
      <div class="saveControls">
        <StatusLine v-if="changed" :message="labels.unsaved" tone="warning" />
        <Btn v-if="sourceOptions.length" aria-haspopup="dialog" @click="openCopy">
          {{ labels.copyFromSite }}
        </Btn>
        <Btn aria-haspopup="dialog" @click="openPreview">
          {{ labels.preview }}
        </Btn>
        <Btn type="submit" variant="submit" :disabled="!changed" :loading="saving">
          {{ labels.save }}
        </Btn>
      </div>
    </div>

    <Callout v-if="hoursIssue?.handle === active" tone="error" live>
      {{ labels.incompleteHours(hoursIssue.index + 1) }}
    </Callout>

    <OrgSchemaIdentity
      v-for="handle in Object.keys(form)"
      v-show="handle === active"
      :id="sites.length > 1 ? `tk-org-panel-${handle}` : undefined"
      :key="handle"
      v-model="form[handle]!"
      :role="sites.length > 1 ? 'tabpanel' : undefined"
      :aria-labelledby="sites.length > 1 ? `tk-org-tab-${handle}` : undefined"
      :data-site-handle="handle"
      :types
      :conditional-fields
      :invalid-address="hoursIssue?.handle === handle ? hoursIssue : undefined"
    />
    <Modal v-model="copyOpen" :title="labels.copyFromSite" narrow>
      <form @submit.prevent="copyFromSite">
        <Field id="tk-org-copy-source" :label="labels.sourceSite">
          <SelectInput id="tk-org-copy-source" v-model="copySource" :options="sourceOptions" fullwidth />
        </Field>
        <p class="light">
          {{ labels.copyExplanation(site.siteName) }}
        </p>
        <div class="buttons">
          <Btn type="submit" variant="submit" :disabled="!copySource">
            {{ labels.replaceDraft }}
          </Btn>
        </div>
      </form>
    </Modal>
    <Modal v-model="previewOpen" :title="labels.previewTitle(site.siteName)" narrow>
      <p v-if="previewPending" role="status">
        {{ labels.previewLoading }}
      </p>
      <Callout v-else-if="previewError" tone="error" live>
        {{ previewError }}
      </Callout>
      <p v-else-if="!previewNodes.length">
        {{ labels.previewEmpty }}
      </p>
      <div v-else class="previewContent">
        <TabGroup v-model="previewTab" :tabs="previewTabs" :label="labels.preview" panels="tk-org-preview" />

        <TabPanel id="summary" panels="tk-org-preview" :active="previewTab">
          <!-- A text summary: its lines closer than the panel's blocks -->
          <div class="previewSummary">
            <div>
              <p class="light">
                {{ identityLabels.types[previewIdentity.type] ?? previewIdentity.type }}
              </p>
              <h2>{{ previewIdentity.name.trim() }}</h2>
            </div>
            <p v-if="previewIdentity.description.trim()">
              {{ previewIdentity.description }}
            </p>
            <dl v-if="previewIdentity.url.trim() || previewIdentity.email.trim() || previewIdentity.telephone.trim() || previewAddresses.length">
              <template v-if="previewIdentity.url.trim()">
                <dt>{{ identityLabels.website }}</dt>
                <dd>{{ previewIdentity.url }}</dd>
              </template>
              <template v-if="previewIdentity.email.trim()">
                <dt>{{ identityLabels.email }}</dt>
                <dd>{{ previewIdentity.email }}</dd>
              </template>
              <template v-if="previewIdentity.telephone.trim()">
                <dt>{{ identityLabels.telephone }}</dt>
                <dd>{{ previewIdentity.telephone }}</dd>
              </template>
              <template v-if="previewAddresses.length">
                <dt>{{ identityLabels.locations }}</dt>
                <dd>
                  <ul>
                    <li v-for="(address, index) in previewAddresses" :key="index">
                      {{ address }}
                    </li>
                  </ul>
                </dd>
              </template>
            </dl>
          </div>
        </TabPanel>
        <TabPanel id="json" panels="tk-org-preview" :active="previewTab">
          <CodeBlock :code="previewCode" wrap />
          <div v-if="clipboardSupported" class="previewActions">
            <Btn @click="copy()">
              {{ copied ? labels.copied : labels.copy }}
            </Btn>
          </div>
        </TabPanel>
      </div>
    </Modal>
  </form>
  <p v-else class="light">
    {{ labels.noSites }}
  </p>
</template>

<style scoped>
.orgSchemaScreen {
  container: orgSchema / inline-size;
}

.editorBar,
.siteBar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-3) var(--tk-space-4);
}

.editorBar {
}

.siteBar > p {
  margin: 0;
}

.saveControls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-3);
  margin-inline-start: auto;
}

.previewContent,
.previewSummary {
  display: grid;
  gap: var(--tk-space-3);
  min-width: 0;
  overflow-wrap: anywhere;
}

.previewContent > p,
.previewSummary p,
.previewSummary h2,
.previewSummary dl,
.previewSummary ul,
.previewSummary dd {
  margin: 0;
}

.previewSummary dt {
  font-weight: 600;
}

.previewSummary dd + dt {
  margin-block-start: var(--tk-space-3);
}

.previewActions {
  display: flex;
  justify-content: flex-end;
}
</style>
