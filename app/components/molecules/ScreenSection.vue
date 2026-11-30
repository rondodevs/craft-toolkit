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
    <div class="toolkitSectionBody">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.sectionHeader {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--tk-space-2) var(--tk-space-4);
  margin-block-end: var(--tk-space-3);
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
  margin: var(--tk-space-1) 0 0;
  color: var(--light-text-color);
  max-width: 48rem;
}

.sectionActions {
  /* Centred on the title's line without making it taller: every section's content starts the
     same distance below its title, with or without buttons */
  margin-block: calc(
    (1lh - var(--ui-control-height, 2.125rem)) / 2
  ); /* spacing-exempt: optical centring on the title */
  display: flex;
  flex-wrap: wrap;
  gap: var(--tk-space-2);
}
</style>
