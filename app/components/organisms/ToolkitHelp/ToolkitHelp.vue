<script setup lang="ts">
import { helpBySection, labels } from './labels'

export interface ToolkitHelpProps {
  section: string
  title: string
}

const props = defineProps<ToolkitHelpProps>()

const seoFragment = `fragment Seo on ToolkitSeo {
  title
  description
  ogTitle
  ogDescription
  image { ...Media }
  robotsContent
  canonical
  ai { summary exclude }
  schema { json }
}

seo { ...Seo }`

const open = ref(false)
const help = computed(() => helpBySection[props.section] ?? [])

watch(() => props.section, () => open.value = false)
</script>

<template>
  <div v-if="help.length" class="toolkitHelp">
    <Btn aria-haspopup="dialog" @click="open = true">
      {{ labels.button }}
    </Btn>
    <Modal v-model="open" :title="labels.title(title)" narrow>
      <div class="content">
        <p v-for="text in help" :key="text" v-html="inlineMarkdown(text)" />
        <CodeBlock v-if="section === 'seo'" :code="seoFragment" />
      </div>
    </Modal>
  </div>
</template>

<style scoped>
.content {
  display: grid;
  gap: var(--tk-space-3);
}

.content > p {
  margin: 0;
}
</style>
