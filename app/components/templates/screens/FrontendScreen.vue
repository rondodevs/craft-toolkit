<script setup lang="ts">
interface FrontendSettings {
  dataCache: boolean
  routeCache: boolean
  cdnCache: boolean
  routeCacheMaxAge: string
  routeCacheExclude: string
  redirects: boolean
  llms: boolean
  internalUrl: string
}

interface FrontendScreenProps {
  isDevMode: boolean
  settings: FrontendSettings
  defaults: Pick<FrontendSettings, 'routeCacheMaxAge' | 'internalUrl'>
  resolvedInternalUrl: string | null
}

const props = defineProps<FrontendScreenProps>()

const emit = defineEmits<{
  saved: [props: FrontendScreenProps]
}>()

const form = useForm(() => props.settings)
const { save, saving } = useScreenSave<FrontendScreenProps>('toolkit/frontend/save', p => emit('saved', p))

const switches = [
  { key: 'dataCache', label: t('Data cache'), instructions: t('Caches GraphQL results.') },
  { key: 'routeCache', label: t('Page cache'), instructions: t('Caches page HTML. Requires the data cache.') },
  { key: 'cdnCache', label: t('CDN headers'), instructions: t('Requires the data cache.') },
  { key: 'redirects', label: t('Redirects'), instructions: t('Applies the rules from Redirects.') },
  { key: 'llms', label: 'llms.txt', instructions: t('Serves /llms.txt from the SEO fields\' AI summaries.') },
] as const

function needsDataCache(key: typeof switches[number]['key']) {
  return !form.value.dataCache && (key === 'routeCache' || key === 'cdnCache')
}
</script>

<template>
  <Callout v-if="isDevMode" tone="warning">
    {{ t('Dev mode: the data cache is off unless you switch it on below.') }}
  </Callout>

  <form @submit.prevent="save(form)">
    <ScreenSection :title="t('Features')">
      <ToggleField
        v-for="item in switches"
        :id="`tk-fe-${item.key}`"
        :key="item.key"
        v-model="form[item.key]"
        :label="item.label"
        :instructions="item.instructions"
        :disabled="needsDataCache(item.key)"
        :disabled-reason="t('Switch on the data cache first.')"
      />
    </ScreenSection>

    <ScreenSection :title="t('Page cache')">
      <Field
        id="tk-fe-routeCacheMaxAge"
        :label="t('Max age (seconds)')"
        :tip="t('Default: {value}', { value: defaults.routeCacheMaxAge })"
      >
        <TextInput id="tk-fe-routeCacheMaxAge" v-model="form.routeCacheMaxAge" type="number" :min="1" :placeholder="defaults.routeCacheMaxAge" />
      </Field>

      <Field
        id="tk-fe-routeCacheExclude"
        :label="t('Never cache')"
        :instructions="t('One path prefix per line, for example /account or /cart.')"
      >
        <TextArea id="tk-fe-routeCacheExclude" v-model="form.routeCacheExclude" code :rows="3" placeholder="/account" />
      </Field>
    </ScreenSection>

    <ScreenSection :title="t('Connection')">
      <Field
        id="tk-fe-internalUrl"
        :label="t('Internal URL')"
        :instructions="t('Craft\'s address on the Docker network. Leave blank to use the detected address or $CRAFT_INTERNAL_URL.')"
        :tip="resolvedInternalUrl ? t('Now: {value}', { value: resolvedInternalUrl }) : t('Now: none, the frontend uses the public URL')"
      >
        <TextInput id="tk-fe-internalUrl" v-model="form.internalUrl" code :placeholder="defaults.internalUrl" />
      </Field>
    </ScreenSection>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        {{ t('Save settings') }}
      </Btn>
    </div>
  </form>
</template>
