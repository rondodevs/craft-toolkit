<script setup lang="ts">
interface Volume {
  id: number
  handle: string
  name: string
  selected: boolean
  hasAverageColorField: boolean
}

interface AverageColorScreenProps {
  enabled: boolean
  volumes: Volume[]
  allowAdminChanges: boolean
}

const props = defineProps<AverageColorScreenProps>()

const emit = defineEmits<{
  saved: [props: AverageColorScreenProps]
}>()

const form = useForm(() => ({
  enabled: props.enabled,
  volumeIds: props.volumes.filter(volume => volume.selected).map(volume => String(volume.id)),
}))

const options = computed(() => props.volumes.map(volume => ({ ...volume, id: String(volume.id) })))
const selected = computed(() => options.value.filter(volume => form.value.volumeIds.includes(volume.id)))

const { save, saving } = useScreenSave<AverageColorScreenProps>('toolkit/average-color/save', p => emit('saved', p))

// The field is added right away: the selection stays as it is, unsaved
const creating = ref<string | null>(null)
const fieldStatus = ref<{ message: string, error: boolean } | null>(null)
const withField = ref<string[]>([])

async function createField(id: string) {
  creating.value = id
  const result = await action('toolkit/average-color/create-field', { volumeId: id })
  creating.value = null
  fieldStatus.value = { message: result.message, error: !result.ok }

  if (result.ok)
    withField.value.push(id)
}

function hasField(volume: { id: string, hasAverageColorField: boolean }) {
  return volume.hasAverageColorField || withField.value.includes(volume.id)
}
</script>

<template>
  <form @submit.prevent="save(form)">
    <ToggleField
      id="tk-average-color-enabled"
      v-model="form.enabled"
      label="Calculate the average color on save"
      instructions="Off: no color is calculated or written when an asset is saved, whatever volumes are selected below."
    />

    <Field
      label="Volumes"
      instructions="The volumes whose images get an average color. Only a volume with an `averageColor` field in its field layout can store it: **Create field** adds one. The `media` volume is selected by default."
    >
      <p v-if="!volumes.length" class="light">
        No volumes found.
      </p>
      <template v-else>
        <div v-if="selected.length" class=":uno: mb-2 flex flex-wrap gap-1.5">
          <Chip
            v-for="volume in selected"
            :key="volume.id"
            :label="volume.name"
            removable
            @remove="form.volumeIds = form.volumeIds.filter(id => id !== volume.id)"
          >
            <template v-if="!hasField(volume)">
              <Badge tone="missing">
                Missing field
              </Badge>
              <Btn
                v-if="allowAdminChanges"
                small
                :loading="creating === volume.id"
                title="Add the &quot;averageColor&quot; field to this volume's field layout"
                @click="createField(volume.id)"
              >
                Create field
              </Btn>
            </template>
          </Chip>
        </div>

        <Combobox
          v-model="form.volumeIds"
          :options
          :text="volume => `${volume.name} (${volume.handle})`"
          placeholder="Search volumes…"
          empty-text="No matching volumes."
        >
          <template #option="{ option }">
            <span>{{ option.name }} ({{ option.handle }})</span>
            <Badge :tone="hasField(option) ? 'ok' : 'missing'">
              {{ hasField(option) ? 'Found' : 'Missing' }}
            </Badge>
          </template>
        </Combobox>

        <StatusLine v-if="fieldStatus" class=":uno: mt-2" :message="fieldStatus.message" :error="fieldStatus.error" tone="success" />
      </template>
    </Field>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        Save settings
      </Btn>
    </div>
  </form>
</template>
