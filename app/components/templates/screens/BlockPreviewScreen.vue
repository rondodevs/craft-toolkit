<script setup lang="ts">
interface BlockPreviewScreenProps {
  enabled: boolean
  focusField: boolean
  highlight: boolean
  cards: 'slideout' | 'none'
}

const props = defineProps<BlockPreviewScreenProps>()

const emit = defineEmits<{
  saved: [props: BlockPreviewScreenProps]
}>()

const form = useForm(() => ({ ...props }))

const cardOptions = [
  { label: 'Open the card in its slideout', value: 'slideout' },
  { label: 'Do nothing', value: 'none' },
]

const { save, saving } = useScreenSave<BlockPreviewScreenProps>('toolkit/block-preview/save', p => emit('saved', p))
</script>

<template>
  <p class="light">
    In Live Preview, hovering a block on the frontend outlines it with its type's name, and clicking it opens that block in the editor on the left: the blocks around it expanded, scrolled to. Alt/⌥ + click is a normal click on the frontend. The frontend marks its blocks with <code>v-craft-block</code> and the <code>CraftBlock</code> fragment (<code>@studio-fes/layer-craft</code>).
  </p>

  <form @submit.prevent="save(form)">
    <Field
      id="tk-block-preview-enabled"
      label="Enable clickable blocks"
      instructions="When disabled, the frontend shows no outlines in Live Preview and clicks are normal clicks."
    >
      <Lightswitch id="tk-block-preview-enabled" v-model="form.enabled" />
    </Field>

    <template v-if="form.enabled">
      <Field
        id="tk-block-preview-focus"
        label="Focus the block's first field"
        instructions="The cursor goes in the block's first field, ready to type. Off: the block is only scrolled to."
      >
        <Lightswitch id="tk-block-preview-focus" v-model="form.focusField" />
      </Field>

      <Field
        id="tk-block-preview-highlight"
        label="Highlight the block"
        instructions="A short outline on the block in the editor, to see where the click took you."
      >
        <Lightswitch id="tk-block-preview-highlight" v-model="form.highlight" />
      </Field>

      <Field
        id="tk-block-preview-cards"
        label="Blocks shown as cards"
        instructions="Matrix fields in cards mode have no block to open in place. A block nested in a card (a grid's column, say) opens inside the card's slideout."
      >
        <SelectInput id="tk-block-preview-cards" v-model="form.cards" :options="cardOptions" />
      </Field>
    </template>

    <div class="buttons">
      <Btn type="submit" variant="submit" :loading="saving">
        Save settings
      </Btn>
    </div>
  </form>
</template>
