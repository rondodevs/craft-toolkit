<script setup lang="ts">
import type { SelectOption } from '~/components/atoms/SelectInput.vue'
import type { StatusColor } from '~/components/atoms/StatusDot.vue'

interface StreamingVideoScreenProps {
  enabled: boolean
  envVar: string
  statuses: { value: string, label: string, color: StatusColor, count: number }[]
  failures: { assetId: number, title: string | null, cpEditUrl: string | null, error: string | null, dateUpdated: string }[]
  settings: { qualities: number[], aboveHd: boolean }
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
    <Callout v-if="!enabled" tone="neutral" :title="t('Switched off')">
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
        :description="t('Queues only the videos switched on that need it: never encoded, replaced, failed, or encoded with other settings. Each video is encoded once per quality, so many or long videos keep the worker busy for a long time and use a lot of disk.')"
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

      <div class="buttons toolkitActionBar">
        <Btn type="submit" variant="submit" :loading="saving">
          {{ t('Save settings') }}
        </Btn>
      </div>
    </form>
  </TabPanel>

  <StreamingVideoGuide v-model="guideOpen" :env-var />
</template>
