<script setup lang="ts">
export interface RedirectScreenProps {
  isDevMode: boolean
  enabled: boolean
  frontendUrl: string
  defaultFrontendUrl: string
  resolvedFrontendUrl: string
}

const props = defineProps<RedirectScreenProps>()

const emit = defineEmits<{
  saved: [props: RedirectScreenProps]
}>()

const form = useForm(() => ({ enabled: props.enabled, frontendUrl: props.frontendUrl }))
const { save, saving } = useScreenSave<RedirectScreenProps>('toolkit/redirect/save', p => emit('saved', p))
</script>

<template>
  <Callout v-if="isDevMode" tone="warning">
    Dev mode: the site root always opens the control panel, whatever is set here.
  </Callout>

  <form @submit.prevent="save(form)">
    <ToggleField
      id="tk-redirect-enabled"
      v-model="form.enabled"
      label="Send the site root to the frontend"
      instructions="Off: GET requests to the site root redirect to &quot;/&quot; instead of the frontend URL below."
    />

    <Field
      id="tk-redirect-url"
      label="Frontend URL"
      instructions="Absolute base URL that GET requests to the site root are redirected to."
      :tip="`Default: ${defaultFrontendUrl} · Now: ${resolvedFrontendUrl}`"
    >
      <TextInput id="tk-redirect-url" v-model="form.frontendUrl" type="url" :placeholder="defaultFrontendUrl" />
    </Field>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        Save settings
      </Btn>
    </div>
  </form>
</template>
