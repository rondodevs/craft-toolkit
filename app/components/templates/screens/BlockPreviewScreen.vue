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
  { label: t('Open the card in its slideout'), value: 'slideout' },
  { label: t('Do nothing'), value: 'none' },
]

const { save, saving } = useScreenSave<BlockPreviewScreenProps>('toolkit/block-preview/save', p => emit('saved', p))
</script>

<template>
  <form @submit.prevent="save(form)">
    <ToggleField
      id="tk-block-preview-enabled"
      v-model="form.enabled"
      :label="t('Clickable blocks in Live Preview')"
      :instructions="t('A block clicked on the frontend opens in the editor. Needs layer-craft\'s `v-craft-block` on the blocks.')"
    />

    <ScreenSection v-if="form.enabled" :title="t('When a block is clicked')">
      <ToggleField
        id="tk-block-preview-focus"
        v-model="form.focusField"
        :label="t('Focus the block\'s first field')"
      />

      <ToggleField
        id="tk-block-preview-highlight"
        v-model="form.highlight"
        :label="t('Highlight the block')"
      />

      <Field
        id="tk-block-preview-cards"
        :label="t('Blocks shown as cards')"
        :instructions="t('What a click does on a block of a Matrix field in cards mode.')"
      >
        <SelectInput id="tk-block-preview-cards" v-model="form.cards" :options="cardOptions" />
      </Field>
    </ScreenSection>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        {{ t('Save settings') }}
      </Btn>
    </div>
  </form>
</template>
