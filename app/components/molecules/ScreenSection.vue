<script setup lang="ts">
import { sectionHeadingLevelKey } from '~/utils/headings'

// A part of a screen: a real heading (so screen readers can jump to it), what it does, its content.
// Sections are spaced apart, never ruled: see app/styles/toolkit-ui.css.
interface ScreenSectionProps {
  title: string
  description?: string
}

defineProps<ScreenSectionProps>()

const id = useId()
// h3 under a Toolkit screen's own h2; h2 on the sidebar pages, whose only heading is Craft's h1
const level = inject(sectionHeadingLevelKey, 3)
</script>

<template>
  <section class="toolkitSection" :aria-labelledby="id">
    <header class="sectionHeader">
      <div class="sectionText">
        <component :is="`h${level}`" :id class="sectionTitle">
          {{ title }}
        </component>
        <p v-if="description || $slots.description" class="sectionDescription">
          <slot name="description">
            <span v-html="inlineMarkdown(description!)" />
          </slot>
        </p>
      </div>
      <div v-if="$slots.actions" class="sectionActions">
        <slot name="actions" />
      </div>
    </header>
    <slot />
  </section>
</template>

<style scoped>
.toolkitSection + .toolkitSection {
  margin-block-start: var(--tk-space-6, 2.25rem);
}

.sectionHeader {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--tk-space-2, 0.5rem) var(--tk-space-4, 1rem);
  margin-block-end: var(--tk-space-4, 1rem);
}

.sectionText {
  flex: 1 1 20rem;
  min-width: 0;
}

.sectionTitle {
  margin: 0;
  font-size: 1rem;
  font-weight: 700;
}

.sectionDescription {
  margin: var(--tk-space-1, 0.25rem) 0 0;
  color: var(--light-text-color);
  max-width: 48rem;
}

.sectionActions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--tk-space-2, 0.5rem);
}
</style>
