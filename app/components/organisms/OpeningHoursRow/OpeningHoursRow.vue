<script setup lang="ts">
import { labels } from './labels'

export interface OpeningHours {
  days: string[]
  opens: string
  closes: string
  allDay?: boolean
}

const emit = defineEmits<{
  remove: []
}>()

const hours = defineModel<OpeningHours>({ required: true })

const days = Object.keys(labels.dayNames) as (keyof typeof labels.dayNames)[]
const overnight = computed(() => !hours.value.allDay && hours.value.opens && hours.value.closes && hours.value.closes < hours.value.opens)

function toggle(day: string, on: boolean) {
  hours.value.days = on ? days.filter(d => d === day || hours.value.days.includes(d)) : hours.value.days.filter(d => d !== day)
}
</script>

<template>
  <div class="openingHoursRow">
    <fieldset class="dayField">
      <legend>{{ labels.days }}</legend>
      <div class="dayButtons">
        <label v-for="day in days" :key="day" :class="{ selected: hours.days.includes(day) }">
          <input
            type="checkbox"
            class="visually-hidden"
            :aria-label="labels.dayNames[day]"
            :checked="hours.days.includes(day)"
            @change="toggle(day, ($event.target as HTMLInputElement).checked)"
          >
          {{ day }}
        </label>
      </div>
      <div class="presets">
        <Btn variant="tertiary" @click="hours.days = days.slice(0, 5)">
          {{ labels.weekdays }}
        </Btn>
        <Btn variant="tertiary" @click="hours.days = days.slice(5)">
          {{ labels.weekend }}
        </Btn>
      </div>
    </fieldset>
    <div class="allDay">
      <Checkbox :model-value="!!hours.allDay" :label="labels.allDay" @update:model-value="hours.allDay = $event" />
    </div>
    <label v-if="!hours.allDay" class="timeField">
      {{ labels.opens }}
      <input v-model="hours.opens" type="time" class="text">
    </label>
    <label v-if="!hours.allDay" class="timeField">
      {{ labels.closes }}
      <input v-model="hours.closes" type="time" class="text">
      <span v-if="overnight" class="light nextDay">{{ labels.nextDay }}</span>
    </label>
    <Btn @click="emit('remove')">
      {{ labels.remove }}
    </Btn>
  </div>
</template>

<style scoped>
.openingHoursRow {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--tk-space-3);
  padding: var(--tk-space-3);
  border: 1px solid var(--hairline-color);
  border-radius: var(--radius-md, 6px);
}

.openingHoursRow > .btn,
.allDay {
  align-self: center;
}

.dayField {
  flex: 1 1 16rem;
  min-width: 0;
  padding: 0;
  margin: 0;
  border: 0;
}

.dayButtons,
.presets {
  display: flex;
  flex-wrap: wrap;
  gap: var(--tk-space-2);
}

.dayButtons label {
  padding: var(--tk-space-2);
  border: 1px solid var(--hairline-color);
  border-radius: var(--radius-sm, 4px);
  cursor: pointer;
}

.dayButtons label.selected {
  border-color: var(--primary-color);
  font-weight: 600;
}

.dayButtons label:focus-within {
  outline: 2px solid var(--primary-color);
  outline-offset: 2px;
}

.presets {
  gap: var(--tk-space-3);
  margin-block-start: var(--tk-space-2);
}

.dayField > legend,
.timeField {
  font-weight: 600;
}

.dayField > legend {
  margin-block-end: var(--tk-space-2);
}

.timeField {
  display: grid;
  gap: var(--tk-space-2);
}
.nextDay {
  font-weight: 400;
}
</style>
