<script setup lang="ts">
import type { OpeningHours } from '../OpeningHoursRow/OpeningHoursRow.vue'
import { labels } from './labels'

export interface OrgSchemaAddressValue {
  streetAddress: string
  addressLocality: string
  addressRegion: string
  postalCode: string
  addressCountry: string
  priceRange: string
  openingHours: OpeningHours[]
}

export interface OrgSchemaAddressProps {
  showAddress: boolean
  showPriceRange: boolean
  showOpeningHours: boolean
}

defineProps<OrgSchemaAddressProps>()

const address = defineModel<OrgSchemaAddressValue>({ required: true })
const id = useId()

const fields = [
  { key: 'streetAddress', label: labels.street, placeholder: labels.street },
  { key: 'addressLocality', label: labels.city, placeholder: labels.city },
  { key: 'addressRegion', label: labels.region, placeholder: labels.region },
  { key: 'postalCode', label: labels.postalCode, placeholder: labels.postalCode },
  { key: 'addressCountry', label: labels.countryCode, placeholder: labels.countryPlaceholder },
] as const
</script>

<template>
  <div class="orgSchemaAddress">
    <div v-if="showAddress" class="addressFields">
      <Field v-for="field in fields" :id="`${id}-${field.key}`" :key="field.key" :class="{ street: field.key === 'streetAddress' }" :label="field.label">
        <TextInput :id="`${id}-${field.key}`" v-model="address[field.key]" :placeholder="field.placeholder" />
      </Field>
    </div>

    <Field
      v-if="showPriceRange"
      :id="`${id}-price`"
      :label="labels.priceRange"
      class=":uno: mt-3 pt-3 border-t border-hairline"
    >
      <TextInput :id="`${id}-price`" v-model="address.priceRange" placeholder="$$" />
    </Field>

    <Field
      v-if="showOpeningHours"
      :label="labels.openingHours"
      class=":uno: mt-3 pt-3 border-t border-hairline"
    >
      <div class=":uno: mb-2 flex flex-col gap-3">
        <OpeningHoursRow
          v-for="(_, index) in address.openingHours"
          :key="index"
          v-model="address.openingHours[index]!"
          @remove="address.openingHours.splice(index, 1)"
        />
      </div>
      <div class="buttons">
        <Btn add @click="address.openingHours.push({ days: [], opens: '', closes: '' })">
          {{ labels.addHours }}
        </Btn>
      </div>
    </Field>
  </div>
</template>

<style scoped>
.orgSchemaAddress {
  min-width: 0;
}

.addressFields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
  gap: 0.75rem;
}

.addressFields > :deep(.field) {
  margin: 0;
}

.street {
  grid-column: 1 / -1;
}
</style>
