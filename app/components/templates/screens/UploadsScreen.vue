<script setup lang="ts">
interface UploadsScreenProps {
  settings: {
    optimize: boolean
    maxDimension: number
    quality: number
    imageLimit: number
    videoLimit: number
    otherLimit: number
  }
  canOptimize: boolean
  craftLimit: number
  minQuality: number
  minDimension: number
  candidates: { count: number, bytes: number }
  lastRun: { images: number, bytes: number, finished: boolean } | null
}

const props = defineProps<UploadsScreenProps>()

const emit = defineEmits<{
  saved: [props: UploadsScreenProps]
}>()

const form = useForm(() => ({ ...props.settings }))

const { save, saving } = useScreenSave<UploadsScreenProps>('toolkit/uploads/save', p => emit('saved', p))

const limits = computed(() => [
  { name: 'imageLimit' as const, label: t('Images (MB)') },
  { name: 'videoLimit' as const, label: t('Videos (MB)') },
  { name: 'otherLimit' as const, label: t('Other files (MB)') },
])

const optimize = useAsyncAction('toolkit/uploads/optimize', {
  confirm: () => t('Optimize the images already uploaded? Their files are replaced and the originals can’t be recovered.'),
})

async function optimizeExisting() {
  const response = await optimize.run()

  if (response?.ok)
    runQueue()
}
</script>

<template>
  <form @submit.prevent="save(form)">
    <ScreenSection
      :title="t('Size limits')"
      :description="t('The largest file editors can upload, per type. Empty or 0: no limit of its own. Files already uploaded stay as they are. Craft’s limit on this site, {limit} MB, always applies.', { limit: craftLimit })"
    >
      <div class="toolkitSettingsGrid">
        <Field v-for="limit in limits" :id="`tk-uploads-${limit.name}`" :key="limit.name" :label="limit.label">
          <TextInput :id="`tk-uploads-${limit.name}`" v-model="form[limit.name]" type="number" inputmode="numeric" :min="0" />
        </Field>
      </div>
    </ScreenSection>

    <ScreenSection
      :title="t('Optimize for the web')"
      :description="t('Large images are resized and compressed when they are uploaded, at a quality where the difference isn’t visible. Color profiles are kept. SVG, GIF, TIFF, AVIF, animated and CMYK images aren’t touched.')"
    >
      <Callout v-if="!canOptimize" tone="warning">
        <p>{{ t('Imagick isn’t available on this server: images are stored as they are uploaded.') }}</p>
      </Callout>

      <ToggleField
        id="tk-uploads-optimize"
        v-model="form.optimize"
        :label="t('Optimize images on upload')"
        :instructions="t('The original file isn’t kept: editors read it where they upload.')"
      />

      <div v-if="form.optimize" class="toolkitSettingsGrid">
        <Field
          id="tk-uploads-dimension"
          :label="t('Longest side (px)')"
          :instructions="t('Larger images are resized to this. At least {min}.', { min: minDimension })"
        >
          <TextInput id="tk-uploads-dimension" v-model="form.maxDimension" type="number" inputmode="numeric" :min="minDimension" />
        </Field>
        <Field
          id="tk-uploads-quality"
          :label="t('JPEG quality')"
          :instructions="t('From {min} to 100. At 92 the difference isn’t visible.', { min: minQuality })"
        >
          <TextInput id="tk-uploads-quality" v-model="form.quality" type="number" inputmode="numeric" :min="minQuality" :max="100" />
        </Field>
      </div>
    </ScreenSection>

    <div class="buttons toolkitActionBar">
      <Btn type="submit" variant="submit" :loading="saving">
        {{ t('Save settings') }}
      </Btn>
    </div>
  </form>

  <ScreenSection
    :title="t('Images already uploaded')"
    :description="t('Applies the saved settings to the images in every volume, in the queue. Names and URLs stay the same, the originals can’t be recovered.')"
  >
    <p>{{ tc(candidates.count, '{count} image to check, {size}.', '{count} images to check, {size}.', { size: filesize(candidates.bytes) }) }}</p>
    <p v-if="lastRun" class="light">
      {{ lastRun.finished
        ? t('Last time: {count} images optimized, {size} saved.', { count: lastRun.images, size: filesize(lastRun.bytes) })
        : t('Running: {count} images optimized so far, {size} saved.', { count: lastRun.images, size: filesize(lastRun.bytes) }) }}
    </p>
    <div class="buttons">
      <Btn :loading="optimize.pending.value" :disabled="!canOptimize || !candidates.count" @click="optimizeExisting">
        {{ t('Optimize existing images') }}
      </Btn>
      <StatusLine v-if="optimize.result.value" :message="optimize.status.value.message" :error="optimize.status.value.error" :tone="optimize.status.value.tone" />
    </div>
  </ScreenSection>
</template>
