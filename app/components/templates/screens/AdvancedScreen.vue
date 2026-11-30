<script setup lang="ts">
const layers = [
  { id: 'craft', label: t('Craft caches') },
  { id: 'frontend', label: t('Frontend cache') },
  { id: 'cloudflare', label: t('Cloudflare cache') },
] as const

type CacheLayer = typeof layers[number]['id']

const selected = ref<CacheLayer[]>(layers.map(layer => layer.id))
const all = computed({
  get: () => selected.value.length === layers.length,
  set: checked => selected.value = checked ? layers.map(layer => layer.id) : [],
})

const { run, pending, status } = useAsyncAction('toolkit/purge/selected', {
  confirm: () => {
    const labels = layers.filter(layer => selected.value.includes(layer.id)).map(layer => layer.label)
    return t('Clear the selected caches? {caches}.', { caches: labels.join(', ') })
  },
  idle: '',
  pending: t('Purging…'),
})

function toggle(id: CacheLayer, checked: boolean) {
  selected.value = checked
    ? [...selected.value, id]
    : selected.value.filter(layer => layer !== id)
}

function purge() {
  if (!pending.value && selected.value.length)
    void run({ layers: selected.value })
}
</script>

<template>
  <section class="advancedScreen">
    <h2>{{ t('Toolkit caches') }}</h2>
    <form @submit.prevent="purge">
      <fieldset class="checkbox-select" :aria-label="t('Cache layers')" :disabled="pending">
        <div class="selectAll">
          <Checkbox v-model="all" :label="t('All')" />
        </div>
        <div v-for="layer in layers" :key="layer.id" class="checkbox-select-item">
          <Checkbox
            :label="layer.label"
            :model-value="selected.includes(layer.id)"
            @update:model-value="toggle(layer.id, $event)"
          />
        </div>
      </fieldset>

      <div class="buttons toolkitActionBar">
        <Btn class="secondary" type="submit" variant="submit" :disabled="!selected.length" :loading="pending">
          {{ all ? t('Purge all caches') : t('Purge selected caches') }}
        </Btn>
        <div class="utility-status" :class="{ error: status.error }" role="status">
          {{ status.message }}
        </div>
      </div>
    </form>
  </section>
</template>

<style scoped>
.selectAll :deep(label) {
  font-weight: 700;
}
</style>
