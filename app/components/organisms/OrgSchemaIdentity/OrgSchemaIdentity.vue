<script setup lang="ts">
import type { OrgSchemaAddressValue } from '../OrgSchemaAddress/OrgSchemaAddress.vue'
import type { PickedAsset } from '~/composables/useElementSelector'
import { hasIncompleteHours } from '../OpeningHoursRow/validation'
import { labels } from './labels'

export interface OrgSchemaLogo extends PickedAsset {
  url?: string | null
}

interface ContactPoint {
  contactType: string
  email: string
  telephone: string
}

export interface OrgSchemaEntry {
  type: string
  name: string
  legalName: string
  url: string
  logo: OrgSchemaLogo | null
  description: string
  email: string
  telephone: string
  sameAs: string[]
  contactPoints?: ContactPoint[]
  additionalProperties?: string
  addresses: OrgSchemaAddressValue[]
}

export interface OrgSchemaIdentityProps {
  types: string[]
  conditionalFields: Record<string, string[]>
  invalidAddress?: { index: number }
}

const props = defineProps<OrgSchemaIdentityProps>()

const entry = defineModel<OrgSchemaEntry>({ required: true })
const id = useId()

// In script: vue-tsc misreads a `//` in a static attribute
const placeholders = { url: 'https://example.com', profile: 'https://www.linkedin.com/company/...' }

const typeOpen = ref(false)
const typeSearch = ref('')
const hasLegacyType = entry.value.type === 'ProfessionalService'
const typeName = (type: string) => labels.types[type] ?? type.replace(/([a-z0-9])([A-Z])/g, '$1 $2')
const typeOptions = computed(() => {
  const term = typeSearch.value.trim().toLowerCase()
  const common = ['Organization', 'LocalBusiness', 'Person', 'Corporation', 'EducationalOrganization', 'MedicalClinic'] // i18n-exempt: schema.org types
  const types = term ? props.types : Array.from(new Set([entry.value.type, ...common])).filter(type => props.types.includes(type))

  return types.filter(type => (type !== 'ProfessionalService' || hasLegacyType)
    && `${type} ${typeName(type)}`.toLowerCase().includes(term))
    .slice(0, 25)
    .map(type => ({ label: typeName(type), value: type }))
})

function chooseType() {
  typeSearch.value = ''
  typeOpen.value = true
}

function applyType(type: string) {
  entry.value.type = type
  typeOpen.value = false
}

const extraOpen = ref(false)
const extraDraft = ref('')
const extraError = ref('')
const extraPending = ref(false)

function openExtra() {
  extraDraft.value = entry.value.additionalProperties ?? ''
  extraError.value = ''
  extraOpen.value = true
}

async function applyExtra() {
  if (extraPending.value)
    return

  const draft = extraDraft.value
  extraError.value = ''
  extraPending.value = true
  const result = await action('toolkit/org-schema/preview', {
    draft: { type: entry.value.type, additionalProperties: draft },
  })
  extraPending.value = false
  if (!extraOpen.value || extraDraft.value !== draft)
    return

  if (!result.ok) {
    extraError.value = result.message
    return
  }

  entry.value.additionalProperties = draft
  extraOpen.value = false
}

// Which fields schema.org defines for the picked type
function shows(field: string) {
  return props.conditionalFields[field]?.includes(entry.value.type) ?? false
}

function emptyAddress(): OrgSchemaAddressValue {
  return { streetAddress: '', addressLocality: '', addressRegion: '', postalCode: '', addressCountry: '', priceRange: '', openingHours: [] }
}

const contactDraft = ref<{ email: string, telephone: string, contactPoints: ContactPoint[] }>()
const profilesDraft = ref<string[]>([])
const profilesOpen = ref(false)
const contactOpen = ref(false)
const contactError = ref<number>()
const locationDraft = ref<OrgSchemaAddressValue>()
const locationOpen = ref(false)
const locationIndex = ref<number | null>(null)
const locationError = ref(false)

function openContact() {
  const { email, telephone, contactPoints = [] } = entry.value
  contactDraft.value = { email, telephone, contactPoints: contactPoints.map(point => ({ ...point })) }
  contactError.value = undefined
  contactOpen.value = true
}

function applyContact() {
  if (!contactDraft.value)
    return

  const incomplete = contactDraft.value.contactPoints.findIndex(point => point.contactType.trim() && !point.email.trim() && !point.telephone.trim())
  if (incomplete !== -1) {
    contactError.value = incomplete
    return
  }

  Object.assign(entry.value, contactDraft.value, {
    contactPoints: contactDraft.value.contactPoints.filter(point => point.email.trim() || point.telephone.trim()),
  })
  contactOpen.value = false
}

function removeContact(index: number) {
  contactDraft.value?.contactPoints.splice(index, 1)
  contactError.value = undefined
}

function openProfiles() {
  profilesDraft.value = [...entry.value.sameAs]
  profilesOpen.value = true
}

function applyProfiles() {
  entry.value.sameAs = profilesDraft.value.map(url => url.trim()).filter(Boolean)
  profilesOpen.value = false
}

function locationLabel(address: OrgSchemaAddressValue, index: number) {
  return [address.streetAddress, address.addressLocality].filter(value => value.trim()).join(', ') || labels.location(index + 1)
}

function openLocation(index: number | null = null) {
  locationIndex.value = index
  const address = index === null ? undefined : entry.value.addresses[index]
  locationDraft.value = address ? JSON.parse(JSON.stringify(address)) as OrgSchemaAddressValue : emptyAddress()
  locationError.value = false
  locationOpen.value = true
}

watch(() => props.invalidAddress, (issue) => {
  if (issue)
    openLocation(issue.index)
})

function applyLocation() {
  const draft = locationDraft.value
  if (!draft)
    return

  locationError.value = shows('openingHours') && hasIncompleteHours(draft.openingHours)
  if (locationError.value)
    return

  if (locationIndex.value === null)
    entry.value.addresses.push(draft)
  else
    entry.value.addresses[locationIndex.value] = draft

  locationOpen.value = false
}

function removeLocation() {
  if (locationIndex.value !== null)
    entry.value.addresses.splice(locationIndex.value, 1)

  locationOpen.value = false
}

async function resolveLogo(assetId: number) {
  const result = await action<OrgSchemaLogo>('toolkit/org-schema/logo', { id: assetId })

  return result.ok ? result.data : null
}

const hasGeneralContact = computed(() => (shows('email') && !!entry.value.email) || (shows('telephone') && !!entry.value.telephone))
const hasContactPoints = computed(() => shows('contactPoint') && !!entry.value.contactPoints?.length)
</script>

<template>
  <div class="orgSchemaIdentity toolkitStack">
    <ScreenSection :title="labels.identity" class="identityPanel">
      <div class="fieldGrid">
        <Field :id="`${id}-name`" :label="labels.name" :tip="entry.name.trim() ? undefined : labels.nameHint">
          <TextInput :id="`${id}-name`" v-model="entry.name" />
        </Field>
        <Field :id="`${id}-type`" :label="labels.identityType">
          <Btn :id="`${id}-type`" class="identityTypeButton" aria-haspopup="dialog" @click="chooseType">
            {{ typeName(entry.type) }} <span aria-hidden="true">▾</span>
          </Btn>
        </Field>
        <Field :id="`${id}-url`" :label="labels.website">
          <TextInput :id="`${id}-url`" v-model="entry.url" type="url" :placeholder="placeholders.url" />
        </Field>
        <Field v-if="shows('legalName')" :id="`${id}-legal`" :label="labels.legalName">
          <TextInput :id="`${id}-legal`" v-model="entry.legalName" />
        </Field>
        <Field :id="`${id}-description`" :label="labels.description" class="wideField">
          <TextArea :id="`${id}-description`" v-model="entry.description" :rows="2" />
        </Field>
        <Field v-if="shows('logoUrl')" :label="labels.logo" class="wideField">
          <AssetPicker v-model="entry.logo" :resolve="resolveLogo" :label="labels.chooseLogo" />
        </Field>
      </div>
    </ScreenSection>

    <ScreenSection v-if="shows('email') || shows('telephone') || shows('contactPoint')" :title="labels.contacts">
      <template #actions>
        <Btn aria-haspopup="dialog" @click="openContact">
          {{ labels.editContacts }}
        </Btn>
      </template>
      <!-- One list, so every row is the same distance from the next -->
      <dl v-if="hasGeneralContact || hasContactPoints" class="contactList">
        <template v-if="hasGeneralContact">
          <dt>{{ labels.generalContact }}</dt>
          <dd>
            <span v-if="shows('email') && entry.email">{{ entry.email }}</span>
            <span v-if="shows('telephone') && entry.telephone">{{ entry.telephone }}</span>
          </dd>
        </template>
        <template v-for="(point, index) in hasContactPoints ? entry.contactPoints ?? [] : []" :key="index">
          <dt>{{ point.contactType || labels.contactNumber(index + 1) }}</dt>
          <dd>
            <span v-if="point.email">{{ point.email }}</span>
            <span v-if="point.telephone">{{ point.telephone }}</span>
          </dd>
        </template>
      </dl>
    </ScreenSection>

    <ScreenSection :title="labels.profiles">
      <template #actions>
        <Btn aria-haspopup="dialog" @click="openProfiles">
          {{ labels.editProfiles }}
        </Btn>
      </template>
      <ul v-if="entry.sameAs.length" class="toolkitList locationList">
        <li v-for="(url, index) in entry.sameAs" :key="index">
          {{ url }}
        </li>
      </ul>
      <p v-else class="light emptyText">
        {{ labels.noProfiles }}
      </p>
    </ScreenSection>

    <ScreenSection v-if="shows('address') || shows('openingHours') || shows('priceRange')" :title="labels.locations">
      <template #actions>
        <Btn add aria-haspopup="dialog" @click="openLocation()">
          {{ labels.addAddress }}
        </Btn>
      </template>
      <ul v-if="entry.addresses.length" class="toolkitList locationList">
        <li v-for="(address, index) in entry.addresses" :key="index" class="sectionBar">
          <span class="summaryText">{{ locationLabel(address, index) }}</span>
          <Btn :aria-label="labels.editLocation(locationLabel(address, index))" aria-haspopup="dialog" @click="openLocation(index)">
            {{ labels.edit }}
          </Btn>
        </li>
      </ul>
    </ScreenSection>

    <div class="advancedLink">
      <Btn variant="tertiary" aria-haspopup="dialog" @click="openExtra">
        {{ labels.additionalProperties }}
      </Btn>
    </div>

    <Modal v-model="typeOpen" :title="labels.identityType" narrow>
      <div class="dialogForm">
        <TextInput v-model="typeSearch" type="search" data-modal-focus :placeholder="labels.searchTypes" :aria-label="labels.searchTypes" />
        <div v-if="typeOptions.length" class="typeResults">
          <Btn
            v-for="option in typeOptions"
            :key="option.value"
            :aria-pressed="entry.type === option.value"
            @click="applyType(option.value)"
          >
            {{ option.label }}
          </Btn>
        </div>
        <p v-else class="light">
          {{ labels.noTypes }}
        </p>
      </div>
    </Modal>

    <Modal v-model="extraOpen" :title="labels.additionalProperties" narrow>
      <form class="dialogForm" @submit.prevent="applyExtra">
        <Field :id="`${id}-extra`" :label="labels.jsonProperties" :instructions="labels.additionalInstructions">
          <TextArea :id="`${id}-extra`" v-model="extraDraft" :rows="8" :placeholder="labels.jsonExample" code />
        </Field>
        <Callout v-if="extraError" tone="error" live>
          {{ extraError }}
        </Callout>
        <div class="dialogButtons">
          <Btn type="submit" variant="submit" :loading="extraPending">
            {{ labels.apply }}
          </Btn>
        </div>
      </form>
    </Modal>

    <Modal v-model="contactOpen" :title="labels.contacts">
      <form v-if="contactDraft" class="dialogForm" @submit.prevent="applyContact">
        <h3>{{ labels.generalContact }}</h3>
        <div class="fieldGrid">
          <Field v-if="shows('email')" :id="`${id}-email`" :label="labels.email">
            <TextInput :id="`${id}-email`" v-model="contactDraft.email" type="email" />
          </Field>
          <Field v-if="shows('telephone')" :id="`${id}-phone`" :label="labels.telephone">
            <TextInput :id="`${id}-phone`" v-model="contactDraft.telephone" type="tel" />
          </Field>
        </div>
        <template v-if="shows('contactPoint')">
          <div class="sectionBar">
            <h3>{{ labels.departmentContacts }}</h3>
            <Btn add @click="contactDraft.contactPoints.push({ contactType: '', email: '', telephone: '' })">
              {{ labels.addContact }}
            </Btn>
          </div>
          <div v-for="(point, index) in contactDraft.contactPoints" :key="index" class="contactEditor">
            <div class="fieldGrid">
              <Field :id="`${id}-purpose-${index}`" :label="labels.purpose">
                <TextInput :id="`${id}-purpose-${index}`" v-model="point.contactType" :placeholder="labels.purposeExample" />
              </Field>
              <Field :id="`${id}-contact-email-${index}`" :label="labels.email">
                <TextInput :id="`${id}-contact-email-${index}`" v-model="point.email" type="email" />
              </Field>
              <Field :id="`${id}-contact-phone-${index}`" :label="labels.telephone">
                <TextInput :id="`${id}-contact-phone-${index}`" v-model="point.telephone" type="tel" />
              </Field>
            </div>
            <Callout v-if="contactError === index" tone="error" live>
              {{ labels.contactRequired }}
            </Callout>
            <Btn :aria-label="labels.removeContact(index + 1)" @click="removeContact(index)">
              {{ labels.remove }}
            </Btn>
          </div>
        </template>
        <div class="dialogButtons">
          <Btn type="submit" variant="submit">
            {{ labels.apply }}
          </Btn>
        </div>
      </form>
    </Modal>

    <Modal v-model="profilesOpen" :title="labels.profiles" narrow>
      <form class="dialogForm" @submit.prevent="applyProfiles">
        <p>{{ labels.profilesHint }}</p>
        <div v-if="profilesDraft.length" class="profileList">
          <div v-for="(_, index) in profilesDraft" :key="index" class="profile">
            <TextInput v-model="profilesDraft[index]" type="url" :placeholder="placeholders.profile" :aria-label="labels.profileUrl(index + 1)" />
            <Btn :aria-label="labels.removeProfile(index + 1)" @click="profilesDraft.splice(index, 1)">
              {{ labels.remove }}
            </Btn>
          </div>
        </div>
        <div class="sectionBar">
          <Btn add @click="profilesDraft.push('')">
            {{ labels.addProfile }}
          </Btn>
          <Btn type="submit" variant="submit">
            {{ labels.apply }}
          </Btn>
        </div>
      </form>
    </Modal>

    <Modal v-model="locationOpen" :title="locationIndex === null || !locationDraft ? labels.addAddress : locationLabel(locationDraft, locationIndex)">
      <form v-if="locationDraft" class="dialogForm" @submit.prevent="applyLocation">
        <OrgSchemaAddress
          v-model="locationDraft"
          :show-address="shows('address')"
          :show-price-range="shows('priceRange')"
          :show-opening-hours="shows('openingHours')"
        />
        <Callout v-if="locationError" tone="error" live>
          {{ labels.hoursError }}
        </Callout>
        <div class="dialogButtons">
          <Btn v-if="locationIndex !== null" class="removeLocation" @click="removeLocation">
            {{ labels.removeLocation }}
          </Btn>
          <Btn type="submit" variant="submit">
            {{ labels.apply }}
          </Btn>
        </div>
      </form>
    </Modal>
  </div>
</template>

<style scoped>
.identityTypeButton {
  width: 100%;
  text-align: start;
}

.identityTypeButton :deep(.label) {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--tk-space-3);
}

.emptyText {
  margin: 0;
}

.dialogForm h3,
.summaryText p {
  margin: 0;
}

.summaryText {
  min-width: 0;
  overflow-wrap: anywhere;
}

.summaryText p {
  margin-block-start: var(--tk-space-1);
}

.sectionBar,
.profile,
.dialogButtons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-2) var(--tk-space-3);
}

.sectionBar {
  justify-content: space-between;
}

.fieldGrid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr));
  gap: var(--tk-space-4);
}

.identityPanel .fieldGrid {
  grid-template-columns: minmax(0, 1fr);
}

@container orgSchema (min-width: 38rem) {
  .identityPanel .fieldGrid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.fieldGrid > :deep(.field) {
  min-width: 0;
  margin: 0;
}

.wideField {
  grid-column: 1 / -1;
}

.locationList > li.sectionBar {
  justify-content: space-between;
}

.profileList {
  display: grid;
  gap: var(--tk-space-3);
}

.dialogButtons {
  justify-content: flex-end;
}

.removeLocation {
  margin-inline-end: auto;
}

.profile > input {
  flex: 1 1 14rem;
  min-width: 0;
}

.typeResults {
  display: grid;
  gap: var(--tk-space-2);
}

.typeResults > .btn {
  justify-content: flex-start;
}

.contactList {
  display: grid;
  grid-template-columns: minmax(8rem, auto) minmax(0, 1fr);
  gap: var(--tk-space-2) var(--tk-space-4);
  margin: 0;
}

.contactList dt {
  font-weight: 600;
}

.contactList dd {
  display: flex;
  flex-wrap: wrap;
  gap: var(--tk-space-1) var(--tk-space-4);
  margin: 0;
  overflow-wrap: anywhere;
}

.contactEditor {
  display: grid;
  gap: var(--tk-space-3);
  padding: var(--tk-space-3) var(--tk-space-4);
  border: 1px solid var(--hairline-color);
  border-radius: var(--tk-radius);
}

.contactEditor > .btn {
  justify-self: end;
}

.locationList {
  overflow-wrap: anywhere;
}

@media (max-width: 38rem) {
  .contactList {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
