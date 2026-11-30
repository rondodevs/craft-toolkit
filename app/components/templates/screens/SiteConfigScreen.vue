<script setup lang="ts">
interface SiteConfig {
  siteName: string
  siteUrl: string
}

interface SiteConfigScreenProps {
  defaults: SiteConfig
  overrides: SiteConfig
  resolved: SiteConfig & { latestSiteConfigUpdate: string | null }
}

const props = defineProps<SiteConfigScreenProps>()

const emit = defineEmits<{
  saved: [props: SiteConfigScreenProps]
}>()

const form = useForm(() => props.overrides)
const { save, saving } = useScreenSave<SiteConfigScreenProps>('toolkit/site-config/save', p => emit('saved', p))
</script>

<template>
  <form @submit.prevent="save(form)">
    <div class="toolkitSettingsGrid">
      <Field id="tk-site-name" :label="t('Site name')">
        <TextInput id="tk-site-name" v-model="form.siteName" :placeholder="defaults.siteName" />
      </Field>

      <Field id="tk-site-url" :label="t('Site URL')">
        <TextInput id="tk-site-url" v-model="form.siteUrl" type="url" :placeholder="defaults.siteUrl" />
      </Field>
    </div>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        {{ t('Save settings') }}
      </Btn>
    </div>
  </form>
</template>
