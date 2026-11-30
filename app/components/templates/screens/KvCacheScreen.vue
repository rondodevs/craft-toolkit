<script setup lang="ts">
import { kvCacheExplorerKey } from '~/composables/useKvCacheExplorer'

interface KvCacheSettings {
  enabled: boolean
  frontendUrl: string
  authToken: string
  authHeaderName: string
  requestTimeout: string
  connectTimeout: string
}

interface KvCacheScreenProps {
  isDevMode: boolean
  settings: KvCacheSettings
  defaults: Omit<KvCacheSettings, 'enabled'>
}

const props = defineProps<KvCacheScreenProps>()

const emit = defineEmits<{
  saved: [props: KvCacheScreenProps]
}>()

const tabs = [
  { id: 'options', label: t('Settings') },
  { id: 'check', label: t('Cache Explorer') },
  { id: 'purge', label: t('Purge Cache') },
]
const tab = ref('options')

const form = useForm(() => props.settings)
const { save, saving } = useScreenSave<KvCacheScreenProps>('toolkit/kv-cache/save', p => emit('saved', p))

const explorer = createKvCacheExplorer()
provide(kvCacheExplorerKey, explorer)
onMounted(explorer.refresh)

const explorerTone = computed(() => {
  const status = explorer.status.value
  return status.error ? 'error' : status.tone === 'success' ? 'success' : 'neutral'
})

const connectionGroups = [
  {
    label: t('Token authentication'),
    instructions: t('Only if the frontend requires one. Blank uses $CACHE_API_TOKEN.'),
    fields: [
      { key: 'authToken', label: t('Auth token'), type: 'password' },
      { key: 'authHeaderName', label: t('Auth header name'), type: 'text' },
    ],
  },
  {
    label: t('Timeouts'),
    instructions: t('Request: the whole purge request. Connect: opening the connection.'),
    fields: [
      { key: 'requestTimeout', label: t('Request timeout (seconds)'), type: 'number' },
      { key: 'connectTimeout', label: t('Connect timeout (seconds)'), type: 'number' },
    ],
  },
] as const
</script>

<template>
  <Callout v-if="isDevMode" tone="warning">
    {{ t('Dev mode: automatic invalidation is off unless you switch it on below.') }}
  </Callout>

  <Callout :tone="explorerTone" :title="t('Frontend connection')" live>
    <p>{{ explorer.status.value.message }}</p>
  </Callout>

  <div class="field">
    <TabGroup v-model="tab" :tabs :label="t('KV Cache sections')" panels="tk-kv" />
  </div>

  <TabPanel id="options" panels="tk-kv" :active="tab">
    <form @submit.prevent="save(form)">
      <ToggleField
        id="tk-kv-enabled"
        v-model="form.enabled"
        :label="t('Purge automatically on save')"
        :instructions="t('When an entry or asset is saved, purge its cache tags on the frontend. Checking, flushing and purging by tag stay available either way.')"
      />

      <Field id="tk-kv-frontendUrl" :label="t('Frontend URL')" :instructions="t('Base URL of the frontend that receives the purge requests.')">
        <TextInput id="tk-kv-frontendUrl" v-model="form.frontendUrl" type="url" :placeholder="defaults.frontendUrl" />
      </Field>

      <details class="toolkitDisclosure" @invalid.capture="($event.currentTarget as HTMLDetailsElement).open = true">
        <summary>{{ t('Advanced connection settings') }}</summary>
        <div class="toolkitDisclosureBody">
          <fieldset v-for="(group, index) in connectionGroups" :key="group.label" class="connectionGroup" :aria-describedby="`tk-kv-connection-help-${index}`">
            <legend>{{ group.label }}</legend>
            <p :id="`tk-kv-connection-help-${index}`" class="light">
              {{ group.instructions }}
            </p>
            <div class="toolkitSettingsGrid">
              <Field v-for="field in group.fields" :id="`tk-kv-${field.key}`" :key="field.key" :label="field.label">
                <TextInput
                  :id="`tk-kv-${field.key}`"
                  v-model="form[field.key]"
                  :type="field.type"
                  :min="field.type === 'number' ? 1 : undefined"
                  :placeholder="String(defaults[field.key])"
                />
              </Field>
            </div>
          </fieldset>
        </div>
      </details>

      <div class="buttons toolkitActionBar">
        <Btn type="submit" variant="submit" :loading="saving">
          {{ t('Save settings') }}
        </Btn>
      </div>
    </form>
  </TabPanel>

  <TabPanel id="check" panels="tk-kv" :active="tab">
    <KvCacheExplorer />
  </TabPanel>
  <TabPanel id="purge" panels="tk-kv" :active="tab">
    <KvCacheTagPurge />
  </TabPanel>
</template>

<style scoped>
.connectionGroup {
  min-width: 0;
  padding: 0;
  border: 0;
  margin: 0;
}

.connectionGroup legend {
  padding: 0;
  font-weight: 700;
}

.connectionGroup > p {
  margin: var(--tk-space-hair) 0 var(--tk-space-3);
}
</style>
