<script setup lang="ts">
import type { SelectOption } from '~/components/atoms/SelectInput.vue'
import type { StatusColor } from '~/components/atoms/StatusDot.vue'

type ProviderHandle = 'cloudflare' | 'mux'
type CredentialKey = 'cloudflareAccountId' | 'cloudflareStreamToken' | 'muxTokenId' | 'muxTokenSecret' | 'muxWebhookSecret'

interface StreamingVideoScreenProps {
  enabled: boolean
  envVar: string
  // The streaming service of the saved setting, null for FFmpeg on this server
  provider: { handle: ProviderHandle, label: string, configured: boolean } | null
  providerOptions: SelectOption[]
  // Why this server can't encode, when nothing does
  localProblem: string | null
  webhookUrls: Record<ProviderHandle, string>
  cloudflareWebhook: boolean
  credentialDefaults: Record<CredentialKey, string>
  envVars: string[]
  statuses: { value: string, label: string, color: StatusColor, count: number }[]
  failures: { assetId: number, title: string | null, cpEditUrl: string | null, error: string | null, dateUpdated: string }[]
  settings: { qualities: number[], aboveHd: boolean, provider: 'local' | ProviderHandle } & Record<CredentialKey, string>
  qualityOptions: SelectOption[]
  segmentDuration: number
  defaultPosterTime: number
  aboveHdBitrates: Record<'1440' | '2160', number>
}

const props = defineProps<StreamingVideoScreenProps>()

const emit = defineEmits<{
  saved: [props: StreamingVideoScreenProps]
}>()

const tabs = [
  { id: 'overview', label: t('Overview') },
  { id: 'settings', label: t('Settings') },
]
const tab = ref('overview')
const guideOpen = ref(false)

const form = useForm(() => props.settings)
const { save, saving } = useScreenSave<StreamingVideoScreenProps>('toolkit/streaming-video/save', p => emit('saved', p))
const queue = useScreenSave<StreamingVideoScreenProps>('toolkit/streaming-video/queue', p => emit('saved', p))
const test = useAsyncAction('toolkit/streaming-video/test')
const webhook = useScreenSave<StreamingVideoScreenProps>('toolkit/streaming-video/register-webhook', p => emit('saved', p))

async function queueVideos() {
  const result = await queue.save({})

  if (result?.ok)
    runQueue()
}

const aboveHdInstructions = computed(() => t('A 1440p source also gets 1440p ({bitrate1440} kbps), a 4K source 1440p and 2160p ({bitrate2160} kbps), so players step up gradually. Sizes in between get the nearest quality below them. A 4K video takes about 190 MB more per minute, and encoding 4K with H.264 on a small server is several times slower than real time. Viewers only get these on large, high-density screens when the frontend caps the quality to the player size.', { bitrate1440: props.aboveHdBitrates['1440'], bitrate2160: props.aboveHdBitrates['2160'] }))
</script>

<template>
  <div class=":uno: field flex gap-2 items-center justify-between">
    <TabGroup v-model="tab" :tabs :label="t('Streaming Video sections')" hash panels="tk-sv" />
    <Btn aria-haspopup="dialog" @click="guideOpen = true">
      {{ t('Frontend, help and costs') }}
    </Btn>
  </div>

  <TabPanel id="overview" panels="tk-sv" :active="tab">
    <Callout v-if="localProblem" tone="warning" :title="t('This server can’t encode videos')">
      <p>{{ localProblem }}</p>
      <p>{{ t('That’s usual on shared hosting. Choose Cloudflare Stream or Mux in Settings: the service encodes and streams the videos, and Craft only sends it each file’s URL. Nothing runs on this server.') }}</p>
      <template #actions>
        <Btn small @click="tab = 'settings'">
          {{ t('Choose a streaming service') }}
        </Btn>
      </template>
    </Callout>
    <Callout v-if="provider && !provider.configured" tone="neutral" :title="t('Switched off')">
      <p>{{ t('Add the {service} credentials in Settings: until then nothing is sent and the frontend plays the original files.', { service: provider.label }) }}</p>
    </Callout>
    <Callout v-else-if="provider" tone="success" :title="t('On')">
      <p>{{ t('New and replaced videos are sent to {service} after saving: it fetches each file from its URL, encodes it and streams it. Craft checks in the queue when it’s ready.', { service: provider.label }) }}</p>
    </Callout>
    <Callout v-else-if="!enabled" tone="neutral" :title="t('Switched off')">
      <p>
        <Translate text="Set {variable} on the app and redeploy: on the craft-php image the same variable installs FFmpeg in the worker. Until then nothing is encoded and {field} is always {null}, so the frontend plays the original files.">
          <template #variable>
            <code>{{ envVar }}=true</code>
          </template>
          <template #field>
            <code>hlsPlaylistUrl</code>
          </template>
          <template #null>
            <code>null</code>
          </template>
        </Translate>
      </p>
    </Callout>
    <Callout v-else tone="success" :title="t('On')">
      <p>
        <Translate text="{variable}: new and replaced videos are encoded in the queue. FFmpeg runs in the queue worker: if it’s missing there, videos fail with “FFmpeg/FFprobe not found”.">
          <template #variable>
            <code>{{ envVar }}=true</code>
          </template>
        </Translate>
      </p>
    </Callout>

    <template v-if="enabled">
      <ScreenSection :title="t('Videos')">
        <dl class=":uno: m-0 gap-2 grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))]">
          <div v-for="status in statuses" :key="status.value" class=":uno: px-4 py-3 border border-hairline rounded-md flex flex-col-reverse">
            <dt><StatusDot :color="status.color" aria-hidden="true" /> {{ status.label }}</dt>
            <dd class=":uno: text-5 font-700 m-0 tabular-nums">
              {{ status.count }}
            </dd>
          </div>
        </dl>
      </ScreenSection>

      <ScreenSection
        :title="t('Encode')"
        :description="provider
          ? t('Queues only the videos that need it: never sent, replaced, failed, or sent to another service. The service fetches the files from their public URL, so this server does no encoding.')
          : t('Queues only the videos switched on that need it: never encoded, replaced, failed, or encoded with other settings. Each video is encoded once per quality, so many or long videos keep the worker busy for a long time and use a lot of disk.')"
      >
        <Btn variant="submit" :loading="queue.saving.value" @click="queueVideos">
          {{ t('Queue videos') }}
        </Btn>
      </ScreenSection>

      <ScreenSection
        v-if="failures.length"
        :title="t('Failed videos')"
        :description="t('Fix the cause, then queue the videos again. Files that aren\'t MP4/MOV, MKV/WebM or MPEG-TS are refused on purpose: convert them to MP4.')"
      >
        <table class="data fullwidth">
          <thead>
            <tr>
              <th>{{ t('Video') }}</th>
              <th>{{ t('Error') }}</th>
              <th>{{ t('When') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="failure in failures" :key="failure.assetId">
              <td>
                <a v-if="failure.cpEditUrl" :href="failure.cpEditUrl">{{ failure.title }}</a>
                <template v-else>
                  #{{ failure.assetId }}
                </template>
              </td>
              <td>
                <div class=":uno: text-2.75 text-error font-mono whitespace-pre-wrap break-words">
                  {{ failure.error ?? t('No error recorded.') }}
                </div>
              </td>
              <td class="nowrap">
                {{ failure.dateUpdated }}
              </td>
            </tr>
          </tbody>
        </table>
      </ScreenSection>
    </template>
  </TabPanel>

  <TabPanel id="settings" panels="tk-sv" :active="tab">
    <form @submit.prevent="save(form)">
      <Field id="tk-sv-provider" :label="t('Encoding')" :instructions="t('Who encodes and streams the videos. FFmpeg needs a server that can run it in the queue worker (craft-php); on shared hosting, choose a streaming service.')">
        <SelectInput id="tk-sv-provider" v-model="form.provider" :options="providerOptions" />
      </Field>

      <template v-if="form.provider === 'cloudflare'">
        <div class="toolkitSettingsGrid">
          <Field id="tk-sv-cf-account" :label="t('Account ID')" :instructions="t('In Cloudflare: Stream → API, or the account’s Overview.')" :tip="t('Default: {value}', { value: credentialDefaults.cloudflareAccountId })">
            <EnvInput id="tk-sv-cf-account" v-model="form.cloudflareAccountId" :env-vars :placeholder="credentialDefaults.cloudflareAccountId" />
          </Field>
          <Field id="tk-sv-cf-token" :label="t('API token')" :instructions="t('A token with Account → Stream → Edit, better in an environment variable.')" :tip="t('Default: {value}', { value: credentialDefaults.cloudflareStreamToken })">
            <EnvInput id="tk-sv-cf-token" v-model="form.cloudflareStreamToken" :env-vars :placeholder="credentialDefaults.cloudflareStreamToken" />
          </Field>
        </div>

        <Callout :tone="cloudflareWebhook ? 'success' : 'neutral'" :title="cloudflareWebhook ? t('Webhook registered') : t('Webhook (optional)')" live>
          <p>{{ t('Without it Craft checks each video in the queue, every few minutes until it’s ready. With it Cloudflare tells this site at once. Cloudflare keeps one webhook per account: registering it here replaces another site’s on the same account.') }}</p>
          <CodeBlock :code="webhookUrls.cloudflare" wrap />
          <template #actions>
            <Btn small :loading="webhook.saving.value" :disabled="provider?.handle !== 'cloudflare'" :title="provider?.handle !== 'cloudflare' ? t('Save the settings first') : undefined" @click="webhook.save({})">
              {{ cloudflareWebhook ? t('Register again') : t('Register webhook') }}
            </Btn>
          </template>
        </Callout>
      </template>

      <template v-else-if="form.provider === 'mux'">
        <div class="toolkitSettingsGrid">
          <Field id="tk-sv-mux-id" :label="t('Access token ID')" :instructions="t('In Mux: Settings → Access Tokens, with Mux Video read and write.')" :tip="t('Default: {value}', { value: credentialDefaults.muxTokenId })">
            <EnvInput id="tk-sv-mux-id" v-model="form.muxTokenId" :env-vars :placeholder="credentialDefaults.muxTokenId" />
          </Field>
          <Field id="tk-sv-mux-secret" :label="t('Secret key')" :instructions="t('Better in an environment variable.')" :tip="t('Default: {value}', { value: credentialDefaults.muxTokenSecret })">
            <EnvInput id="tk-sv-mux-secret" v-model="form.muxTokenSecret" :env-vars :placeholder="credentialDefaults.muxTokenSecret" />
          </Field>
        </div>

        <Field id="tk-sv-mux-webhook" :label="t('Webhook signing secret (optional)')" :instructions="t('Without a webhook Craft checks each video in the queue, every few minutes until it’s ready. To be told at once, add a webhook in Mux (Settings → Webhooks) with the URL below, then paste its signing secret here.')" :tip="t('Default: {value}', { value: credentialDefaults.muxWebhookSecret })">
          <EnvInput id="tk-sv-mux-webhook" v-model="form.muxWebhookSecret" :env-vars :placeholder="credentialDefaults.muxWebhookSecret" />
        </Field>
        <CodeBlock :code="webhookUrls.mux" wrap />
      </template>

      <template v-if="form.provider !== 'local'">
        <Callout tone="info">
          <p>{{ t('The service fetches each video from its public URL: the volume needs public URLs that the internet can reach, so it doesn’t work from a local install or a site behind a password. The original stays in Craft. The service bills for storage and minutes watched: see Frontend, help and costs.') }}</p>
        </Callout>
      </template>

      <template v-else>
        <Field
          :label="t('Qualities')"
          :instructions="t('Only qualities up to the source height are encoded, never upscaled. Fewer qualities take less disk and less encoding time; dropping 1080p also caps the traffic of desktop viewers. A source smaller than every selected quality gets one stream at its own size.')"
        >
          <CheckboxGroup v-model="form.qualities" :options="qualityOptions as { label: string, value: number }[]" />
        </Field>

        <ToggleField id="tk-sv-above-hd" v-model="form.aboveHd" :label="t('Above 1080p, up to the source')" :instructions="aboveHdInstructions" />

        <Callout tone="info">
          <p>
            <Translate text="Changing the qualities doesn’t touch the videos already encoded: save, then {queue} on the Overview tab to re-encode them.">
              <template #queue>
                <strong>{{ t('Queue videos') }}</strong>
              </template>
            </Translate>
          </p>
        </Callout>

        <p class="light">
          {{ t('H.264 video, stereo AAC 48 kHz audio, {seconds}-second segments with keyframes aligned across qualities. Each quality’s peak bitrate is 7% above its target. All default qualities of a 1080p video take about 80 MB per minute, on top of the original.', { seconds: segmentDuration }) }}
        </p>
      </template>

      <div class="buttons toolkitActionBar">
        <Btn type="submit" variant="submit" :loading="saving" :disabled="test.pending.value">
          {{ t('Save settings') }}
        </Btn>
        <template v-if="provider && form.provider === provider.handle">
          <Btn :loading="test.pending.value" :disabled="saving" @click="test.run()">
            {{ t('Test connection') }}
          </Btn>
          <StatusLine
            v-if="test.pending.value || test.result.value"
            :message="test.status.value.message"
            :error="test.status.value.error"
            :tone="test.status.value.tone"
          />
        </template>
      </div>
    </form>
  </TabPanel>

  <StreamingVideoGuide v-model="guideOpen" :env-var />
</template>
