<script setup lang="ts">
import type { VNode } from 'vue'

// A sentence with markup in it, translated whole: `{name}` in the text is the slot of that name
// (a <code>, a link) or `params.name`, wherever the language puts it.
//   <Translate text="Set {var} on the app.">
//     <template #var><code>CRAFT_X=true</code></template>
//   </Translate>
interface TranslateProps {
  text: string
  params?: Record<string, string | number>
}

const props = defineProps<TranslateProps>()
const slots = defineSlots<Record<string, () => VNode[]>>()

function render() {
  // The key is the `text` prop: the guard collects it from the templates that use <Translate>
  return t(props.text).split(/(\{\w+\})/).map((part) => { // i18n-exempt: see above
    const name = part.match(/^\{(\w+)\}$/)?.[1]

    if (!name)
      return part
    if (slots[name])
      return slots[name]()
    return name in (props.params ?? {}) ? String(props.params![name]) : part
  })
}
</script>

<template>
  <component :is="render" />
</template>
