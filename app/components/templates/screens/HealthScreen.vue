<script setup lang="ts">
interface Check {
  label: string
  status: 'ok' | 'warn' | 'fail' | 'skip'
  message: string
  link?: { url: string, label: string } | null
}

interface Group {
  label: string
  checks: Check[]
}

interface HealthScreenProps {
}

defineProps<HealthScreenProps>()

const state = {
  ok: { label: t('Passed'), color: 'green' },
  warn: { label: t('Needs attention'), color: 'orange' },
  fail: { label: t('Failed'), color: 'red' },
  skip: { label: t('Skipped'), color: 'disabled' },
} as const

const groups = ref<Group[]>([])

const check = useAsyncAction<{ groups: Group[] }>('toolkit/health/check', {
  idle: t('not checked'),
  pending: t('checking…'),
})

// The summary's color comes from the worst check, not from the request succeeding
const summaryTone = computed(() => {
  if (check.pending.value)
    return 'pending'
  const statuses = groups.value.flatMap(group => group.checks.map(item => item.status))
  if (statuses.includes('fail'))
    return 'error'
  if (statuses.includes('warn'))
    return 'warning'
  return statuses.length ? 'success' : 'neutral'
})

async function runCheck() {
  const result = await check.run()

  if (result?.ok)
    groups.value = result.data.groups
}

onMounted(runCheck)
</script>

<template>
  <div class="healthToolbar">
    <StatusLine :message="check.status.value.message" :error="check.status.value.error" :tone="summaryTone" />
    <Btn :loading="check.pending.value" @click="runCheck">
      {{ t('Check again') }}
    </Btn>
  </div>

  <ScreenSection v-for="group in groups" :key="group.label" :title="group.label">
    <ul class="toolkitCheckList">
      <li v-for="item in group.checks" :key="item.label">
        <StatusDot :color="state[item.status].color" aria-hidden="true" />
        <div>
          <strong>{{ item.label }}</strong>
          <span class="visually-hidden"> · {{ state[item.status].label }}</span>
          <p>{{ item.message }} <a v-if="item.link" :href="item.link.url">{{ item.link.label }} →</a></p>
        </div>
      </li>
    </ul>
  </ScreenSection>
</template>

<style scoped>
.healthToolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--tk-space-3);
}
</style>
