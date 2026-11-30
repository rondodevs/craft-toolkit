<script setup lang="ts">
import type { BlockPreset } from '~/utils/blockPresets'

/**
 * "Add preset" next to a Matrix field's "New block" (FieldHandlers), inline or cards mode: a modal
 * with the presets of Toolkit → Block Presets, by group, and a click pastes the chosen one at the
 * end of the field.
 */
interface BlockPresetsButtonProps {
  inputId: string
  fieldId: number
  fieldName: string
  siteId: number
}

const props = defineProps<BlockPresetsButtonProps>()

// Craft's button row of the field: the button goes next to "New block". In cards mode Craft builds
// it in JavaScript, a moment after the island mounts
const target = shallowRef<HTMLElement | null>(null)
onMounted(() => {
  let tries = 0
  const find = () => {
    target.value = nestedInputOf(props.inputId)?.buttons ?? null
    if (!target.value && ++tries < 50)
      setTimeout(find, 100)
  }
  find()
})

const open = ref(false)
const loading = ref(false)
const error = ref('')
const presets = ref<BlockPreset[]>([])
const search = ref('')
const inserting = ref<number | null>(null)

const matching = computed(() => {
  const query = search.value.trim().toLowerCase()
  return presets.value.filter(preset => !query
    || preset.title.toLowerCase().includes(query)
    || preset.group.toLowerCase().includes(query)
    || preset.blockTypes.some(type => type.toLowerCase().includes(query)))
})
const { page, total, pageItems, pageSize } = useListPagination(matching, 12)

async function show() {
  open.value = true
  page.value = 1
  loading.value = true
  error.value = ''

  // Again each time: presets edited meanwhile in another tab show up
  const result = await action<{ presets: BlockPreset[] }>('toolkit/block-presets/presets', { fieldId: props.fieldId, siteId: props.siteId }, 'GET')
  loading.value = false

  if (result.ok)
    presets.value = result.data.presets
  else
    error.value = result.message
}
watch(search, () => {
  page.value = 1
})

const groups = computed(() => {
  const byGroup = new Map<string, BlockPreset[]>()
  for (const preset of pageItems.value)
    byGroup.set(preset.group, [...(byGroup.get(preset.group) ?? []), preset])

  return [...byGroup].map(([name, items]) => ({ name: name || t('Other presets'), items }))
})

const input = () => nestedInputOf(props.inputId)

function insertable(preset: BlockPreset) {
  return !!input()?.canPaste(preset.items)
}

async function choose(preset: BlockPreset) {
  const field = input()
  if (!field || inserting.value)
    return

  inserting.value = preset.id
  try {
    const added = await insertPreset(field, preset.items)
    open.value = false
    Craft.cp?.displaySuccess(t('Preset “{preset}” added', { preset: preset.title }))
    // Craft focuses the first new block without scrolling to it
    added[0]?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
  catch (e: any) {
    Craft.cp?.displayError(e?.message || t('Unable to add the preset.'))
  }
  finally {
    inserting.value = null
  }
}
</script>

<template>
  <Teleport v-if="target" :to="target">
    <Btn aria-haspopup="dialog" variant="dashed" add @click="show">
      {{ t('Add preset') }}
    </Btn>
  </Teleport>

  <Modal v-model="open" :title="t('Add a preset to {field}', { field: fieldName })">
    <div class=":uno: mb-4">
      <TextInput v-model="search" type="search" :placeholder="t('Search presets…')" :aria-label="t('Search presets')" data-modal-focus />
    </div>

    <p v-if="loading" class="light">
      {{ t('Loading presets…') }}
    </p>
    <p v-else-if="error" class="error">
      {{ error }}
    </p>
    <p v-else-if="!presets.length" class="light">
      {{ t('No presets for this field yet. Presets are entries of the “Block presets” section, with blocks in this field.') }}
    </p>
    <p v-else-if="!groups.length" class="light">
      {{ t('No presets match “{search}”.', { search }) }}
    </p>

    <section v-for="group in loading || error ? [] : groups" :key="group.name" class=":uno: mb-6">
      <h4 class=":uno: text-gray-550 mb-2 mt-0">
        {{ group.name }}
      </h4>
      <div class=":uno: gap-4 grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))]">
        <button
          v-for="preset in group.items"
          :key="preset.id"
          type="button"
          class=":uno: p-0 text-left border border-hairline rounded-2 bg-white cursor-pointer transition-shadow overflow-hidden focus-visible:(outline-2 outline-blue-500 outline) disabled:(opacity-50 cursor-not-allowed) hover:enabled:shadow-md"
          :disabled="!insertable(preset) || inserting !== null"
          :title="insertable(preset) ? t('Add “{preset}”', { preset: preset.title }) : t('This field can’t take these blocks (block types or maximum reached)')"
          @click="choose(preset)"
        >
          <div class=":uno: bg-gray-050 flex aspect-[16/10] items-center justify-center">
            <img v-if="preset.screenshot" :src="preset.screenshot" alt="" class=":uno: h-full w-full object-cover object-top">
            <span v-else class=":uno: text-sm text-gray-500 p-3 text-center">{{ preset.blockTypes.join(' · ') }}</span>
          </div>
          <div class=":uno: px-3 py-2">
            <strong class=":uno: block">{{ preset.title }}</strong>
            <span class=":uno: text-xs text-gray-500">
              {{ inserting === preset.id ? t('Adding…') : tc(preset.items.length, '{count} block', '{count} blocks') }}
            </span>
          </div>
        </button>
      </div>
    </section>
    <ListPagination v-if="!loading && !error" v-model="page" :total :page-size="pageSize" :label="t('Preset pages')" />
  </Modal>
</template>
