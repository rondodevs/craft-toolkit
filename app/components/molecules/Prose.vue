<template>
  <!-- Long help text: readable line length, spaced headings, numbered lists -->
  <div class=":uno: prose max-w-275">
    <slot />
  </div>
</template>

<style scoped>
.prose > :deep(:is(p, ul, ol)) {
  max-width: 75ch;
}

.prose :deep(h3) {
  font-size: 16px;
  margin-block: var(--tk-space-6) var(--tk-space-2);
}

.prose :deep(ol) {
  list-style: decimal;
  padding-inline-start: var(--tk-space-5);
}

.prose :deep(li + li) {
  margin-block-start: var(--tk-space-1);
}

.prose :deep(pre) {
  max-width: 75ch;
  margin-block: var(--tk-space-2) var(--tk-space-3);
  padding: var(--tk-space-3) var(--tk-space-4);
  border: 1px solid var(--hairline-color);
  border-radius: 6px;
  background: var(--gray-050);
  overflow-x: auto;
}
</style>
