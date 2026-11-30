<script setup lang="ts">
import type { CloudflareRule } from './CloudflareRules.vue'
import type { StatusColor } from '~/components/atoms/StatusDot.vue'

interface Check {
  label: string
  status: 'ok' | 'warn' | 'fail' | 'skip'
  message: string
  link?: { url: string, label: string }
}

interface CloudflareEdgeCheckProps {
  cacheRuleName: string
  cacheRuleExpression: string | null
}

const props = defineProps<CloudflareEdgeCheckProps>()

// Craft's status dots
const colors: Record<Check['status'], StatusColor> = { ok: 'green', warn: 'orange', fail: 'red', skip: 'disabled' }
const statusLabels: Record<Check['status'], string> = { ok: t('Passed'), warn: t('Needs attention'), fail: t('Failed'), skip: t('Skipped') }

const checks = ref<Check[]>([])
const ruleAction = ref<'create' | 'fix' | null>(null)

const check = useAsyncAction<{ checks: Check[], ruleAction: 'create' | 'fix' | null }>('toolkit/cloudflare/check-edge-cache', {
  idle: t('not checked'),
  pending: t('checking…'),
})

async function runCheck() {
  const result = await check.run()

  checks.value = result?.ok ? result.data.checks : []
  ruleAction.value = result?.ok ? result.data.ruleAction : null
}

// With a rule already on the zone the button rewrites it, never adds a second one
const createRule = useAsyncAction('toolkit/cloudflare/create-cache-rule', {
  pending: t('creating the rule…'),
  confirm: () => ruleAction.value === 'fix'
    ? t('Overwrite the existing Cache Rule with the “{name}” settings?', { name: props.cacheRuleName })
    : t('Create the Cache Rule “{name}” on the Cloudflare zone?', { name: props.cacheRuleName }),
})

// Checks again once the rule is written, so the list shows the new state
async function writeRule() {
  const result = await createRule.run()

  if (result?.ok)
    await runCheck()
  else if (result)
    check.status.value = createRule.status.value
}

const rulesOpen = ref(false)
const rules = useAsyncAction<{ host: string | null, rules: CloudflareRule[], tokenUrl?: string }>('toolkit/cloudflare/list-cache-rules')

function showRules() {
  rulesOpen.value = true
  rules.run()
}
</script>

<template>
  <ScreenSection :title="t('Edge cache check')">
    <template #description>
      <Translate text="Requests the Frontend URL like a visitor and checks that the frontend sends {header} ({variable}), that the site is proxied, that Cloudflare serves pages from its cache, and that it never caches a Craft preview. With the “Zone → Cache Rules → Edit” permission it checks the Cache Rule too, and can create or fix it.">
        <template #header>
          <code>CDN-Cache-Control</code>
        </template>
        <template #variable>
          <code>NUXT_CDN_CACHE_ENABLED</code>
        </template>
      </Translate>
    </template>
    <template #actions>
      <Btn :loading="check.pending.value" @click="runCheck">
        {{ t('Check edge cache') }}
      </Btn>
      <Btn aria-haspopup="dialog" :loading="rules.pending.value" @click="showRules">
        {{ t('View Cache Rules') }}
      </Btn>
    </template>

    <StatusLine :message="check.status.value.message" :error="check.status.value.error" :tone="check.status.value.tone" />

    <ul v-if="checks.length" class="toolkitCheckList">
      <li v-for="item in checks" :key="item.label">
        <StatusDot :color="colors[item.status] ?? 'disabled'" aria-hidden="true" />
        <div>
          <strong>{{ item.label }}</strong>
          <span class="visually-hidden"> · {{ statusLabels[item.status] }}</span>
          <p>
            {{ item.message }}
            <a v-if="item.link" :href="item.link.url" target="_blank" rel="noopener noreferrer">{{ item.link.label }}<span aria-hidden="true"> ↗</span><span class="visually-hidden">{{ t('(opens in a new tab)') }}</span></a>
          </p>
        </div>
      </li>
    </ul>

    <div v-if="ruleAction" class="buttons toolkitActionBar">
      <Btn variant="submit" :loading="createRule.pending.value" @click="writeRule">
        {{ ruleAction === 'fix' ? t('Fix Cache Rule') : t('Create Cache Rule') }}
      </Btn>
    </div>
  </ScreenSection>

  <ScreenSection v-if="cacheRuleExpression" :title="t('Create the Cache Rule by hand')">
    <template #description>
      <Translate text="Caching → Cache Rules → Create rule, name {name}, {eligible}, Edge TTL {edge}, Browser TTL {browser}, and this expression:">
        <template #name>
          <code>{{ cacheRuleName }}</code>
        </template>
        <!-- i18n-exempt: Cloudflare's setting names, as its dashboard shows them -->
        <template #eligible>
          <em>Eligible for cache</em>
        </template>
        <!-- i18n-exempt: as above -->
        <template #edge>
          <em>Use cache-control header if present, bypass cache if not</em>
        </template>
        <!-- i18n-exempt: as above -->
        <template #browser>
          <em>Respect origin TTL</em>
        </template>
      </Translate>
    </template>
    <CodeBlock :code="cacheRuleExpression" wrap />
  </ScreenSection>

  <Modal v-model="rulesOpen" :title="t('Cloudflare Cache Rules')">
    <p v-if="rules.pending.value" class="light">
      {{ t('Loading…') }}
    </p>
    <template v-else-if="rules.result.value && !rules.result.value.ok">
      <p class="error">
        {{ rules.result.value.message || t('Could not read the Cache Rules.') }}
      </p>
      <p v-if="rules.result.value.data.tokenUrl">
        <a :href="rules.result.value.data.tokenUrl" target="_blank" rel="noopener noreferrer">{{ t('Create token on Cloudflare ↗') }}</a>
      </p>
    </template>
    <CloudflareRules v-else-if="rules.result.value" :host="rules.result.value.data.host" :rules="rules.result.value.data.rules" />
  </Modal>
</template>
