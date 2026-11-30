<script setup lang="ts">
import { labels } from './labels'

export interface SeoScreenProps {
  etherInstalled: boolean
  etherInComposer: boolean
  etherFields: { name: string, handle: string, missing: boolean }[]
  etherRedirectCount: number
  layoutRulesEditable: boolean
  toolkitFields: { name: string, handle: string, cpEditUrl: string }[]
  usages: {
    entryType: { name: string, handle: string, cpEditUrl: string }
    fieldHandle: string
    rules: string[]
  }[]
  orgSchemaFields: { name: string, handle: string, cpEditUrl: string }[]
  canMigrate: boolean
  fieldsUrl: string
}

const props = defineProps<SeoScreenProps>()

const emit = defineEmits<{
  saved: [props: SeoScreenProps]
}>()

const migrationOpen = ref(false)

const migrate = useAsyncAction<{ props: SeoScreenProps }>('toolkit/seo/migrate-ether', {
  confirm: labels.confirmMigration,
})

async function runMigration() {
  const result = await migrate.run()

  if (result) {
    notify(result)
    if (result.ok) {
      migrationOpen.value = false
      emit('saved', result.data.props)
    }
  }
}

const fieldPages = useListPagination(() => props.toolkitFields)
const usagePages = useListPagination(() => props.usages)
const legacyPages = useListPagination(() => props.orgSchemaFields)
const hasLegacyFields = computed(() => props.etherInstalled || props.etherFields.length > 0)
</script>

<template>
  <Callout v-if="hasLegacyFields || etherInComposer" tone="warning">
    <p>{{ hasLegacyFields ? labels.migrationNotice : labels.composerNotice }}</p>
    <template v-if="hasLegacyFields" #actions>
      <Btn aria-haspopup="dialog" small @click="migrationOpen = true">
        {{ labels.reviewMigration }}
      </Btn>
    </template>
  </Callout>

  <ScreenSection :title="labels.fields">
    <template #actions>
      <Btn :href="fieldsUrl" small>
        {{ labels.manageFields }}
      </Btn>
    </template>

    <ul v-if="toolkitFields.length" class="toolkitList">
      <li v-for="field in fieldPages.pageItems.value" :key="field.handle">
        <a :href="field.cpEditUrl">{{ field.name }}</a>
        <code class="light">{{ field.handle }}</code>
      </li>
    </ul>
    <Callout v-else tone="neutral">
      {{ labels.emptyFields }}
    </Callout>
    <ListPagination v-model="fieldPages.page.value" :total="fieldPages.total.value" :page-size="fieldPages.pageSize" :label="t('SEO field pages')" />
  </ScreenSection>

  <ScreenSection :title="labels.rules">
    <Callout v-if="!layoutRulesEditable" tone="warning">
      {{ labels.unavailable }}
    </Callout>
    <div v-if="usages.length" class="toolkitTableRegion">
      <table class="data fullwidth">
        <caption class="visually-hidden">
          {{ labels.rules }}
        </caption>
        <thead>
          <tr>
            <th scope="col">
              {{ labels.entryType }}
            </th>
            <th scope="col">
              {{ labels.seoField }}
            </th>
            <th scope="col">
              {{ labels.ruleColumn }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="usage in usagePages.pageItems.value" :key="`${usage.entryType.handle}-${usage.fieldHandle}`">
            <td><a :href="usage.entryType.cpEditUrl">{{ usage.entryType.name }}</a></td>
            <td><code>{{ usage.fieldHandle }}</code></td>
            <td>
              <template v-if="usage.rules.length">
                <Badge tone="ok">
                  {{ labels.customRules }}
                </Badge>
                <span class="light ruleNames">{{ usage.rules.join(', ') }}</span>
              </template>
              <span v-else class="light">{{ labels.defaults }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <Callout v-else tone="neutral">
      {{ labels.emptyRules }}
    </Callout>
    <ListPagination v-model="usagePages.page.value" :total="usagePages.total.value" :page-size="usagePages.pageSize" :label="t('SEO rule pages')" />
  </ScreenSection>

  <ScreenSection v-if="orgSchemaFields.length" :title="labels.legacySchema" :description="labels.legacySchemaInstructions">
    <ul class="toolkitList">
      <li v-for="field in legacyPages.pageItems.value" :key="field.handle">
        <a :href="field.cpEditUrl">{{ field.name }}</a>
        <code class="light">{{ field.handle }}</code>
      </li>
    </ul>
    <ListPagination v-model="legacyPages.page.value" :total="legacyPages.total.value" :page-size="legacyPages.pageSize" :label="t('Legacy field pages')" />
  </ScreenSection>

  <Modal v-model="migrationOpen" :title="labels.migration" narrow>
    <p>{{ labels.migrationInstructions }}</p>
    <ul v-if="etherFields.length" class="bullets">
      <li v-for="field in etherFields" :key="field.handle">
        {{ field.name }} <code>{{ field.handle }}</code>
        <span v-if="field.missing" class="light"> · {{ labels.missingPlugin }}</span>
      </li>
    </ul>
    <p v-if="etherRedirectCount">
      {{ labels.redirectsToImport(etherRedirectCount) }}
    </p>
    <Callout tone="info">
      {{ labels.migrationReview }}
    </Callout>
    <div v-if="canMigrate" class="buttons">
      <Btn variant="submit" :loading="migrate.pending.value" @click="runMigration">
        {{ etherFields.length ? labels.migrateFields : labels.uninstall }}
      </Btn>
    </div>
    <Callout v-else tone="warning">
      {{ labels.migrateInDev }}
    </Callout>
  </Modal>
</template>

<style scoped>
.ruleNames {
  margin-inline-start: var(--tk-space-2);
}
</style>
