<script setup lang="ts">
import { labels } from './labels'

export interface StaticLabel {
  key: string
  mode: 'single' | 'plural'
  singleValue: string
  zeroValue: string
  manyValue: string
  translationPending?: boolean
}

const label = defineModel<StaticLabel>({ required: true })
const id = useId()
const modes = [
  { label: labels.single, value: 'single' },
  { label: labels.plural, value: 'plural' },
]
</script>

<template>
  <div class="labelFields">
    <div class="labelDetails">
      <Field :id="`${id}-key`" :label="labels.key">
        <TextInput :id="`${id}-key`" v-model="label.key" required code placeholder="label.key" spellcheck="false" data-modal-focus />
      </Field>
      <Field :id="`${id}-mode`" :label="labels.type">
        <SelectInput :id="`${id}-mode`" v-model="label.mode" :options="modes" fullwidth />
      </Field>
    </div>
    <Field v-if="label.mode === 'single'" :id="`${id}-single`" :label="labels.text">
      <TextInput :id="`${id}-single`" v-model="label.singleValue" />
    </Field>
    <div v-else class="pluralFields">
      <Field :id="`${id}-zero`" :label="labels.zero">
        <TextInput :id="`${id}-zero`" v-model="label.zeroValue" />
      </Field>
      <Field :id="`${id}-one`" :label="labels.one">
        <TextInput :id="`${id}-one`" v-model="label.singleValue" />
      </Field>
      <Field :id="`${id}-many`" :label="labels.many">
        <TextInput :id="`${id}-many`" v-model="label.manyValue" />
      </Field>
    </div>
  </div>
</template>

<style scoped>
.labelFields,
.labelDetails,
.pluralFields {
  display: grid;
  gap: var(--tk-space-4);
}

.labelDetails {
  grid-template-columns: minmax(0, 2fr) minmax(7rem, 1fr);
}

.pluralFields {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.labelFields :deep(.field) {
  margin: 0;
}

@media (max-width: 480px) {
  .labelDetails,
  .pluralFields {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
