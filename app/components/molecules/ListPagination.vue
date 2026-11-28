<script setup lang="ts">
const props = defineProps<{
  total: number
  pageSize: number
  disabled?: boolean
  label?: string
}>()

const page = defineModel<number>({ required: true })
const pages = computed(() => Math.ceil(props.total / props.pageSize))
const first = computed(() => (page.value - 1) * props.pageSize + 1)
const last = computed(() => Math.min(page.value * props.pageSize, props.total))
</script>

<template>
  <nav v-if="pages > 1" class="listPagination" :aria-label="label || 'Pagination'">
    <span class="light" role="status">{{ first }}–{{ last }} of {{ total }}</span>
    <div class="pageActions">
      <Btn :disabled="disabled || page <= 1" @click="page--">
        Previous
      </Btn>
      <Btn :disabled="disabled || page >= pages" @click="page++">
        Next
      </Btn>
    </div>
  </nav>
</template>

<style scoped>
.listPagination,
.pageActions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--tk-space-2);
}

.listPagination {
  justify-content: space-between;
  margin-block-start: var(--tk-space-3);
}
</style>
