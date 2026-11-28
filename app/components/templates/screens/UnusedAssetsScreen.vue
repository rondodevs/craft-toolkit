<script setup lang="ts">
import type { SelectOption } from '~/components/atoms/SelectInput.vue'

interface UnusedAsset {
  id: number
  title: string
  filename: string
  cpEditUrl: string
  thumbUrl: string | null
  size: number
  dateCreated: string
}

interface UnusedAssetsResult {
  volumeName: string
  total: number
  page: number
  assets: UnusedAsset[]
}

interface UnusedAssetsScreenProps {
  volumes: SelectOption[]
  volumeId: number | null
  usedWhen: string[]
  pageSize: number
}

const props = defineProps<UnusedAssetsScreenProps>()

const volumeId = ref(props.volumeId)
const result = ref<UnusedAssetsResult | null>(null)
const checked = ref<number[]>([])
watch(volumeId, () => {
  result.value = null
  checked.value = []
})

function show(next: UnusedAssetsResult) {
  result.value = next
  checked.value = []
}

const find = useAsyncAction<UnusedAssetsResult>('toolkit/unused-assets/find')

async function findUnused(page = 1) {
  const scannedVolume = volumeId.value
  if (scannedVolume === null || busy.value)
    return

  const response = await find.run({ volumeId: scannedVolume, page })
  if (volumeId.value !== scannedVolume)
    return

  if (response?.ok)
    show(response.data)
  else if (response)
    notify(response)
}

const trash = useAsyncAction<{ result: UnusedAssetsResult }>('toolkit/unused-assets/trash', {
  confirm: () => `Move ${checked.value.length} assets to the trash?`,
})

async function trashChecked() {
  const scannedVolume = volumeId.value
  if (scannedVolume === null || !checked.value.length || busy.value)
    return

  const response = await trash.run({ volumeId: scannedVolume, assetIds: checked.value, page: result.value?.page })

  if (response) {
    notify(response)
    if (response.ok && volumeId.value === scannedVolume)
      show(response.data.result)
  }
}

const busy = computed(() => find.pending.value || trash.pending.value)

const allChecked = computed({
  get: () => !!result.value?.assets.length && checked.value.length === result.value.assets.length,
  set: on => checked.value = on ? result.value!.assets.map(asset => asset.id) : [],
})

function toggle(id: number, on: boolean) {
  checked.value = on ? [...checked.value, id] : checked.value.filter(other => other !== id)
}

const totalSize = computed(() => filesize(result.value?.assets.reduce((sum, asset) => sum + asset.size, 0) ?? 0))
</script>

<template>
  <form class="assetToolbar" @submit.prevent="findUnused()">
    <label for="tk-unused-volume">Volume</label>
    <SelectInput id="tk-unused-volume" v-model="volumeId" :options="volumes" :disabled="busy" />
    <Btn type="submit" :loading="find.pending.value" :disabled="volumeId === null || busy">
      Find unused assets
    </Btn>
  </form>

  <details class="toolkitDisclosure">
    <summary>How the scan works</summary>
    <div class="toolkitDisclosureBody">
      <p>An asset is never listed when:</p>
      <ul class="bullets light">
        <!-- Written by the service, with <code> in it -->
        <li v-for="reason in usedWhen" :key="reason" v-html="reason" />
      </ul>
      <p class="light">
        Plugins that store asset IDs in their own tables or JSON (e.g. some SEO plugins) aren't seen: check the list before trashing.
      </p>
    </div>
  </details>

  <template v-if="result">
    <Callout v-if="!result.assets.length" tone="success" live>
      No unused assets in <strong>{{ result.volumeName }}</strong>.
    </Callout>

    <form v-else @submit.prevent="trashChecked">
      <p role="status">
        <strong>{{ result.total }}</strong> unused {{ result.total === 1 ? 'asset' : 'assets' }} in <strong>{{ result.volumeName }}</strong>,
        {{ totalSize }}{{ result.total > pageSize ? ' on this page' : '' }}.
      </p>
      <div class="assetSelectionBar">
        <span class="light" aria-live="polite">{{ checked.length }} selected on this page</span>
        <Btn type="submit" :loading="trash.pending.value" :disabled="!checked.length || busy">
          Move to trash
        </Btn>
      </div>

      <div class="assetTable">
        <table class="data fullwidth">
          <thead>
            <tr>
              <th class="checkbox-cell">
                <Checkbox v-model="allChecked" label="Select all assets on this page" hidden-label />
              </th>
              <th>Asset</th>
              <th>Size</th>
              <th>Uploaded</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="asset in result.assets" :key="asset.id">
              <td class="checkbox-cell">
                <Checkbox :model-value="checked.includes(asset.id)" :label="asset.filename" hidden-label @update:model-value="toggle(asset.id, $event)" />
              </td>
              <td>
                <a :href="asset.cpEditUrl" class=":uno: inline-flex gap-2 items-center" target="_blank">
                  <img v-if="asset.thumbUrl" :src="asset.thumbUrl" alt="" class=":uno: rounded-sm size-7.5 object-cover">
                  {{ asset.title }}<span class="visually-hidden"> (opens in a new tab)</span>
                </a>
              </td>
              <td class="nowrap">
                {{ filesize(asset.size) }}
              </td>
              <td class="nowrap">
                {{ asset.dateCreated }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ListPagination :model-value="result.page" :total="result.total" :page-size="pageSize" :disabled="busy" label="Unused asset pages" @update:model-value="findUnused" />

    </form>
  </template>
</template>

<style scoped>
.assetToolbar,
.assetSelectionBar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.assetToolbar label {
  font-weight: 600;
}

.assetToolbar + .toolkitDisclosure {
  margin-block-start: var(--tk-space-3);
}

.assetSelectionBar {
  justify-content: space-between;
  margin-block: 0.75rem;
}

.assetTable {
  overflow-x: auto;
}
</style>
