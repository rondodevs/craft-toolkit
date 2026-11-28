<script setup lang="ts">
interface CloudflareSettings {
  cloudflareEnabled: boolean
  cloudflareZoneId: string
  cloudflareApiToken: string
}

interface CloudflareScreenProps {
  isDevMode: boolean
  settings: CloudflareSettings
  defaults: Omit<CloudflareSettings, 'cloudflareEnabled'>
  envVars: string[]
  createTokenUrl: string
  advancedUrl: string
  cacheRuleName: string
  cacheRuleExpression: string | null
}

const props = defineProps<CloudflareScreenProps>()

const emit = defineEmits<{
  saved: [props: CloudflareScreenProps]
}>()

const tabs = [
  { id: 'settings', label: 'Settings' },
  { id: 'edge-cache', label: 'Edge Cache' },
  { id: 'purge', label: 'Purge' },
]
const tab = ref('settings')

const form = useForm(() => props.settings)
const verify = useAsyncAction('toolkit/cloudflare/verify')
const { save, saving } = useScreenSave<CloudflareScreenProps>('toolkit/cloudflare/save', (updated) => {
  verify.result.value = undefined
  emit('saved', updated)
})
const purge = useAsyncAction('toolkit/cloudflare/purge-everything', {
  pending: 'purging…',
  confirm: 'Purge the whole Cloudflare zone?',
})
</script>

<template>
  <Callout v-if="isDevMode && !form.cloudflareEnabled" tone="warning">
    Dev mode: Cloudflare is never purged from here unless you switch it on below.
  </Callout>

  <div class="field">
    <TabGroup v-model="tab" :tabs label="Cloudflare sections" panels="tk-cf" />
  </div>

  <TabPanel id="settings" panels="tk-cf" :active="tab">
    <form @submit.prevent="save(form)">
      <ToggleField
        id="tk-cf-enabled"
        v-model="form.cloudflareEnabled"
        label="Purge Cloudflare after the KV cache"
        instructions="Off by default in dev mode, so a local install never purges the production zone."
      />

      <Field
        id="tk-cf-zone"
        label="Zone ID"
        instructions="In Cloudflare: the domain → Overview → Zone ID."
        :tip="`Default: ${defaults.cloudflareZoneId}`"
      >
        <EnvInput id="tk-cf-zone" v-model="form.cloudflareZoneId" :env-vars :placeholder="defaults.cloudflareZoneId" />
      </Field>

      <Field
        id="tk-cf-token"
        label="API token"
        instructions="Use an environment variable such as `$CLOUDFLARE_API_TOKEN`. The token needs Cache Purge, plus Cache Rules Edit to manage the cache rule."
        :tip="`Default: ${defaults.cloudflareApiToken}`"
      >
        <EnvInput id="tk-cf-token" v-model="form.cloudflareApiToken" :env-vars :placeholder="defaults.cloudflareApiToken" />
      </Field>

      <Callout tone="neutral" title="No token yet?">
        <p>Create one with the right permissions, then choose this site's zone under <em>Zone Resources</em>.</p>
        <template #actions>
          <Btn :href="createTokenUrl" small>
            Create token on Cloudflare
          </Btn>
        </template>
      </Callout>

      <div class="buttons toolkitActionBar">
        <Btn type="submit" variant="submit" :loading="saving" :disabled="verify.pending.value">
          Save settings
        </Btn>
        <Btn :loading="verify.pending.value" :disabled="saving" @click="verify.run()">
          Verify saved settings
        </Btn>
        <StatusLine
          v-if="verify.pending.value || verify.result.value"
          :message="verify.status.value.message"
          :error="verify.status.value.error"
          :tone="verify.status.value.tone"
        />
      </div>
    </form>
  </TabPanel>

  <TabPanel id="edge-cache" panels="tk-cf" :active="tab">
    <CloudflareEdgeCheck :cache-rule-name :cache-rule-expression />
  </TabPanel>

  <TabPanel id="purge" panels="tk-cf" :active="tab">
    <ScreenSection title="Emergency purge">
      <template #description>
        Clears the whole Cloudflare zone: every page is fetched from the frontend again. To refresh the frontend's cache too, use <a :href="advancedUrl">Purge all caches</a>.
      </template>
      <div class="buttons toolkitActionBar">
        <Btn :loading="purge.pending.value" @click="purge.run()">
          Purge Cloudflare cache
        </Btn>
        <StatusLine v-if="purge.result.value || purge.pending.value" :message="purge.status.value.message" :error="purge.status.value.error" :tone="purge.status.value.tone" />
      </div>
    </ScreenSection>
  </TabPanel>
</template>
