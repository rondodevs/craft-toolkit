<script setup lang="ts">
interface MatrixField {
  id: number
  handle: string
  name: string
  viewMode: 'blocks' | 'cards' | 'index'
  selected: boolean
  inPresets: boolean
}

interface Volume {
  id: number
  name: string
  handle: string
}

interface BlockPresetsScreenProps {
  enabled: boolean
  cards: boolean
  fields: MatrixField[]
  volumeId: number | null
  volumes: Volume[]
  status: {
    sectionExists: boolean
    sectionUrl: string | null
    presetCount: number
  }
  allowAdminChanges: boolean
}

const props = defineProps<BlockPresetsScreenProps>()

const emit = defineEmits<{
  saved: [props: BlockPresetsScreenProps]
}>()

const form = useForm(() => ({
  enabled: props.enabled,
  cards: props.cards,
  fieldIds: props.fields.filter(field => field.selected).map(field => String(field.id)),
  volumeId: props.volumeId ? String(props.volumeId) : '',
}))

const options = computed(() => props.fields.map(field => ({ ...field, id: String(field.id) })))
const selected = computed(() => options.value.filter(field => form.value.fieldIds.includes(field.id)))
const viewModes = { blocks: 'Inline', cards: 'Cards', index: 'Element index' } as const

// Where the button shows: inline always, cards when allowed, never in the element index mode
function offersPresets(field: Pick<MatrixField, 'viewMode'>) {
  return field.viewMode === 'blocks' || (field.viewMode === 'cards' && form.value.cards)
}
const volumeOptions = computed(() => [
  { label: 'Any volume', value: '' },
  ...props.volumes.map(volume => ({ label: volume.name, value: String(volume.id) })),
])

// The section follows the saved fields: some chosen but not in the presets' layout yet
const needsSetUp = computed(() => !props.status.sectionExists || props.fields.some(field => field.selected && !field.inPresets))

const { save, saving } = useScreenSave<BlockPresetsScreenProps>('toolkit/block-presets/save', p => emit('saved', p))

const settingUp = ref(false)
async function setUp() {
  settingUp.value = true
  const result = await action<{ props?: BlockPresetsScreenProps }>('toolkit/block-presets/set-up')
  settingUp.value = false
  notify(result)

  if (result.ok && result.data.props)
    emit('saved', result.data.props)
}
</script>

<template>
  <form @submit.prevent="save(form)">
    <ToggleField
      id="tk-block-presets-enabled"
      v-model="form.enabled"
      label="Block presets"
      instructions="An “Add preset” button next to “New block”. Switching it off keeps the presets."
    />

    <Field
      label="Matrix fields"
      instructions="Choose the fields that show the Add preset button."
    >
      <p v-if="!fields.length" class="light">
        No Matrix fields found.
      </p>
      <template v-else>
        <div v-if="selected.length" class=":uno: mb-2 flex flex-wrap gap-1.5">
          <Chip
            v-for="field in selected"
            :key="field.id"
            :label="field.name"
            removable
            @remove="form.fieldIds = form.fieldIds.filter(id => id !== field.id)"
          >
            <Badge :tone="offersPresets(field) ? 'neutral' : 'warning'" :title="offersPresets(field) ? '' : 'No “Add preset” button in this view mode'">
              {{ viewModes[field.viewMode] }}
            </Badge>
            <Badge v-if="status.sectionExists" :tone="field.inPresets ? 'ok' : 'missing'">
              {{ field.inPresets ? 'In presets' : 'Not in presets yet' }}
            </Badge>
          </Chip>
        </div>

        <Combobox
          v-model="form.fieldIds"
          :options
          :text="field => `${field.name} (${field.handle})`"
          placeholder="Search Matrix fields…"
          empty-text="No matching fields."
        >
          <template #option="{ option }">
            <span>{{ option.name }} ({{ option.handle }})</span>
            <Badge>{{ viewModes[option.viewMode] }}</Badge>
          </template>
        </Combobox>
      </template>
    </Field>

    <ToggleField
      id="tk-block-presets-cards"
      v-model="form.cards"
      label="Also on fields shown as cards"
      instructions="Shows the button next to “New” in cards mode too."
    />

    <Field
      id="tk-block-presets-volume"
      label="Screenshots volume"
      instructions="Where the presets' screenshots are uploaded."
    >
      <SelectInput id="tk-block-presets-volume" v-model="form.volumeId" :options="volumeOptions" />
    </Field>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        Save settings
      </Btn>
    </div>
  </form>

  <ScreenSection title="Presets section" class="presetsSection">
    <template #description>
      <template v-if="status.sectionExists">
        {{ status.presetCount }} {{ status.presetCount === 1 ? 'preset' : 'presets' }}.
        <a v-if="status.sectionUrl" :href="status.sectionUrl">Manage the presets</a>
      </template>
      <template v-else>
        The “Block presets” section doesn't exist yet: set it up after saving the fields above.
      </template>
    </template>

    <Callout v-if="needsSetUp && !allowAdminChanges" tone="warning">
      Admin changes are disabled in this environment: set up the presets where they're allowed, then deploy the project config.
    </Callout>
    <Callout v-else-if="needsSetUp" tone="info" :title="status.sectionExists ? 'The section is out of date' : 'Set up the section'">
      <p>Creates (or updates) the “Block presets” section and its entry type: title, group, screenshot, and the saved Matrix fields.</p>
      <template #actions>
        <Btn :loading="settingUp" @click="setUp">
          {{ status.sectionExists ? 'Update the presets section' : 'Set up the presets section' }}
        </Btn>
      </template>
    </Callout>
  </ScreenSection>
</template>

<style scoped>
.presetsSection {
  margin-block-start: var(--tk-space-6);
}
</style>
