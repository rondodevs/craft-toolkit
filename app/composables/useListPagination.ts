/** Paginate an already-filtered list without changing the underlying order. */
export function useListPagination<T>(items: MaybeRefOrGetter<readonly T[]>, pageSize = 25) {
  const page = ref(1)
  const total = computed(() => toValue(items).length)
  const pages = computed(() => Math.max(1, Math.ceil(total.value / pageSize)))

  watch(pages, (count) => {
    page.value = Math.min(page.value, count)
  }, { flush: 'sync' })

  const start = computed(() => (page.value - 1) * pageSize)
  const pageItems = computed(() => toValue(items).slice(start.value, start.value + pageSize))

  return { page, total, start, pageItems, pageSize }
}
