<script setup lang="ts">
interface ModalProps {
  title: string
  narrow?: boolean
}

defineProps<ModalProps>()

const open = defineModel<boolean>({ default: false })

// Teleported out of the island: on Craft 6 it needs the island's compat class itself
const craft6 = !!document.querySelector('[data-tk-app].tk-c6')

const dialog = useTemplateRef<HTMLElement>('dialog')
let opener: HTMLElement | null = null

watch(open, async (visible) => {
  if (visible) {
    opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
    await nextTick()
    const panel = dialog.value
    const target = panel?.querySelector<HTMLElement>('[data-modal-focus]') ?? panel
    target?.focus()
  }
  else {
    await nextTick()
    if (open.value)
      return

    if (opener?.isConnected && document.activeElement === document.body)
      opener.focus({ preventScroll: true })
    opener = null
  }
}, { immediate: true })

// Handle Escape before Garnish so that a surrounding slideout stays open.
useEventListener(window, 'keydown', (event: KeyboardEvent) => {
  const panel = dialog.value
  if (!open.value || !panel || panel !== [...document.querySelectorAll('[data-toolkit-dialog]')].at(-1))
    return

  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    open.value = false
  }
  else if (event.key === 'Tab') {
    const items = [...panel.querySelectorAll<HTMLElement>('a[href], button, input, select, textarea, [tabindex]')]
      .filter(element => element.tabIndex >= 0 && !element.matches(':disabled') && element.getClientRects().length)
    const active = document.activeElement
    const end = event.shiftKey ? items[0] : items.at(-1)
    if (active === end || !panel.contains(active) || active === panel || !items.length) {
      event.preventDefault()
      const next = event.shiftKey ? items.at(-1) : items[0]
      const target = next ?? panel
      target.focus()
    }
  }
}, { capture: true })
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class=":uno: bg-black/50 flex items-center inset-0 justify-center fixed z-1000"
      :class="{ 'tk-c6': craft6 }"
      @click.self="open = false"
    >
      <div
        ref="dialog"
        data-toolkit-dialog
        tabindex="-1"
        class=":uno: text-text rounded-2 bg-white flex flex-col max-h-[calc(100dvh-2rem)] shadow-[0_10px_40px_rgb(0_0_0/30%)]"
        :class="narrow ? ':uno: w-[min(560px,90vw)]' : ':uno: w-[min(900px,90vw)]'"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
      >
        <div class=":uno: px-4 py-3 border-b border-hairline flex shrink-0 gap-3 items-center justify-between">
          <h3 class=":uno: m-0">
            {{ title }}
          </h3>
          <Btn @click="open = false">
            {{ t('Close') }}
          </Btn>
        </div>
        <div class=":uno: toolkitDialogBody p-4 overflow-auto">
          <slot />
        </div>
      </div>
    </div>
  </Teleport>
</template>
