<script setup lang="ts">
export interface Tab {
  id: string
  label: string
}

export interface TabGroupProps {
  tabs: Tab[]
  label: string
  small?: boolean
  // Keeps the tab in the URL hash, so a reload reopens it
  hash?: boolean
  // Ties each tab to its TabPanel (same prefix): screen readers then say which panel a tab shows
  panels?: string
}

const props = defineProps<TabGroupProps>()

const active = defineModel<string>({ required: true })

onMounted(() => {
  const initial = window.location.hash.slice(1)

  if (props.hash && props.tabs.some(tab => tab.id === initial))
    active.value = initial
})

function select(id: string) {
  active.value = id

  if (props.hash)
    history.replaceState(null, '', `#${id}`)
}

function moveFocus(event: KeyboardEvent) {
  const tabs = (event.currentTarget as HTMLElement).querySelectorAll<HTMLButtonElement>('[role="tab"]')
  const index = props.tabs.findIndex(tab => tab.id === active.value)
  const last = tabs.length - 1
  let next: number

  switch (event.key) {
    case 'ArrowLeft':
      next = index <= 0 ? last : index - 1
      break
    case 'ArrowRight':
      next = index >= last ? 0 : index + 1
      break
    case 'Home':
      next = 0
      break
    case 'End':
      next = last
      break
    default:
      return
  }

  const tab = props.tabs[next]
  if (tab) {
    event.preventDefault()
    select(tab.id)
    tabs[next]?.focus()
  }
}
</script>

<template>
  <div
    class="tabGroup btngroup"
    :class="{ small }"
    role="tablist"
    :aria-label="label"
    @keydown="moveFocus"
  >
    <button
      v-for="tab in tabs"
      :id="panels ? `${panels}-tab-${tab.id}` : undefined"
      :key="tab.id"
      type="button"
      class="btn"
      :class="{ active: tab.id === active, small }"
      role="tab"
      :aria-selected="tab.id === active"
      :tabindex="tab.id === active ? 0 : -1"
      :aria-controls="panels ? `${panels}-panel-${tab.id}` : undefined"
      @click="select(tab.id)"
    >
      {{ tab.label }}
    </button>
  </div>
</template>
