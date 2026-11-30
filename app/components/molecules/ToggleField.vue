<script setup lang="ts">
// An on/off setting: the switch next to its label, so the two read as one (and a click on the
// label toggles it). The one layout for every switch in the Toolkit's screens.
interface ToggleFieldProps {
  id: string
  label: string
  // Posted with Craft's form (an entry's field), as Craft's own lightswitch does
  name?: string
  instructions?: string
  disabled?: boolean
  // Why it's disabled, shown in place of the instructions' end
  disabledReason?: string
}

const props = defineProps<ToggleFieldProps>()

const on = defineModel<boolean>({ default: false })

const helpId = computed(() => `${props.id}-help`)
</script>

<template>
  <div class="field toolkitToggleField" :class="{ disabled }">
    <Lightswitch
      :id
      v-model="on"
      :name
      :disabled
      :aria-describedby="instructions || (disabled && disabledReason) ? helpId : undefined"
    />
    <div class="toggleText">
      <label :for="id" class="toggleLabel">{{ label }}</label>
      <p v-if="instructions || (disabled && disabledReason)" :id="helpId" class="toggleHelp">
        <span v-if="instructions" v-html="inlineMarkdown(instructions)" />
        <em v-if="disabled && disabledReason" class="disabledReason">{{ disabledReason }}</em>
      </p>
    </div>
  </div>
</template>

<style scoped>
.toolkitToggleField {
  display: flex;
  align-items: flex-start;
  gap: var(--tk-space-3);
}

/* Craft's switch is 34×22: line it up with the label's first line */
.toolkitToggleField > :deep(.lightswitch) {
  flex: none;
  margin-block-start: var(--tk-space-hair);
}

.toggleText {
  min-width: 0;
}

.toggleLabel {
  font-weight: 600;
  cursor: pointer;
}

.disabled .toggleLabel {
  cursor: default;
  color: var(--light-text-color);
}

.disabledReason {
  display: block;
}

.toggleHelp {
  margin: var(--tk-space-hair) 0 0;
  color: var(--light-text-color);
}
</style>
