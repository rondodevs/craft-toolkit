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
  <p class="light">
    Ready-made blocks editors add to a Matrix field in one click, from an “Add preset” button next to “New block”. A preset is an entry of the “Block presets” section, with the same Matrix field as the pages: build it with Craft's own editor, nested blocks included, and add a screenshot of how it looks on the site.
  </p>

  <form @submit.prevent="save(form)">
    <Field
      id="tk-block-presets-enabled"
      label="Enable block presets"
      instructions="When disabled, no “Add preset” button is shown; the presets stay in their section."
    >
      <Lightswitch id="tk-block-presets-enabled" v-model="form.enabled" />
    </Field>

    <Field
      label="Matrix fields"
      instructions="The fields that offer presets: usually the page builder (“blocks”), and any other (“archiveBlocks”…). Each preset shows up only in the fields it has blocks in. A preset can hold a whole grid with its columns, so nested fields don't need their own."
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
          placeholder="Search Matrix fields..."
          empty-text="No matching fields."
        >
          <template #option="{ option }">
            <span>{{ option.name }} ({{ option.handle }})</span>
            <Badge>{{ viewModes[option.viewMode] }}</Badge>
          </template>
        </Combobox>
      </template>
    </Field>

    <Field
      id="tk-block-presets-cards"
      label="Also on fields shown as cards"
      instructions="Matrix fields in cards mode (each block opens in a slideout) get the button too, next to their “New” button. Inline fields always do; fields shown as an element index never do."
    >
      <Lightswitch id="tk-block-presets-cards" v-model="form.cards" />
    </Field>

    <Field
      id="tk-block-presets-volume"
      label="Screenshots volume"
      instructions="Where the presets' screenshots are uploaded."
    >
      <SelectInput id="tk-block-presets-volume" v-model="form.volumeId" :options="volumeOptions" />
    </Field>

    <div class="buttons">
      <Btn type="submit" variant="submit" :loading="saving">
        Save settings
      </Btn>
    </div>
  </form>

  <hr>

  <h3>Presets section</h3>
  <p v-if="status.sectionExists" class="light">
    {{ status.presetCount }} {{ status.presetCount === 1 ? 'preset' : 'presets' }}.
    <a v-if="status.sectionUrl" :href="status.sectionUrl">Manage the presets</a>
  </p>
  <p v-else class="light">
    The “Block presets” section doesn't exist yet: set it up after saving the fields above.
  </p>

  <Note v-if="needsSetUp && !allowAdminChanges" error>
    Admin changes are disabled in this environment: set up the presets where they're allowed, then deploy the project config.
  </Note>
  <div v-else-if="needsSetUp" class="buttons">
    <Btn :loading="settingUp" @click="setUp">
      {{ status.sectionExists ? 'Update the presets section' : 'Set up the presets section' }}
    </Btn>
  </div>
  <p v-if="needsSetUp" class="light">
    Creates (or updates) the “Block presets” section and its entry type: title, group, screenshot, and the saved Matrix fields.
  </p>
</template>
