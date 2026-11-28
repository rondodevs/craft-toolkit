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
const migrationOpen = ref(false)
const hasLegacyFields = computed(() => props.etherInstalled || props.etherFields.length > 0)
</script>

<template>
  <div class="seoScreen">
    <div v-if="hasLegacyFields || etherInComposer" class="noticeRow">
      <p class="warning with-icon">
        {{ hasLegacyFields ? labels.migrationNotice : labels.composerNotice }}
      </p>
      <Btn v-if="hasLegacyFields" small @click="migrationOpen = true">
        {{ labels.reviewMigration }}
      </Btn>
    </div>

    <section aria-labelledby="seo-fields-heading">
      <div class="heading">
        <h3 id="seo-fields-heading">{{ labels.fields }}</h3>
        <Btn :href="fieldsUrl" small>
          {{ labels.manageFields }}
        </Btn>
      </div>

      <ul v-if="toolkitFields.length" class="fieldList">
        <li v-for="field in fieldPages.pageItems.value" :key="field.handle">
          <a :href="field.cpEditUrl">{{ field.name }}</a>
          <code class="light">{{ field.handle }}</code>
        </li>
      </ul>
      <p v-else class="empty light">
        {{ labels.emptyFields }}
      </p>
      <ListPagination v-model="fieldPages.page.value" :total="fieldPages.total.value" :page-size="fieldPages.pageSize" label="SEO field pages" />
    </section>

    <section aria-labelledby="seo-rules-heading">
      <h3 id="seo-rules-heading">{{ labels.rules }}</h3>
      <p v-if="!layoutRulesEditable" class="warning with-icon">
        {{ labels.unavailable }}
      </p>
      <div v-if="usages.length" class="tableRegion">
        <table class="data fullwidth" aria-labelledby="seo-rules-heading">
          <thead>
            <tr>
              <th scope="col">{{ labels.entryType }}</th>
              <th scope="col">{{ labels.seoField }}</th>
              <th scope="col">{{ labels.ruleColumn }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="usage in usagePages.pageItems.value" :key="`${usage.entryType.handle}-${usage.fieldHandle}`">
              <td><a :href="usage.entryType.cpEditUrl">{{ usage.entryType.name }}</a></td>
              <td><code>{{ usage.fieldHandle }}</code></td>
              <td>
                <template v-if="usage.rules.length">
                  <Badge tone="ok">{{ labels.customRules }}</Badge>
                  <span class="light ruleNames">{{ usage.rules.join(', ') }}</span>
                </template>
                <span v-else class="light">{{ labels.defaults }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="empty light">
        {{ labels.emptyRules }}
      </p>
      <ListPagination v-model="usagePages.page.value" :total="usagePages.total.value" :page-size="usagePages.pageSize" label="SEO rule pages" />
    </section>

    <section v-if="orgSchemaFields.length" aria-labelledby="seo-legacy-schema-heading">
      <h3 id="seo-legacy-schema-heading">{{ labels.legacySchema }}</h3>
      <p class="warning with-icon">
        {{ labels.legacySchemaInstructions }}
      </p>
      <ul class="fieldList">
        <li v-for="field in legacyPages.pageItems.value" :key="field.handle">
          <a :href="field.cpEditUrl">{{ field.name }}</a>
          <code class="light">{{ field.handle }}</code>
        </li>
      </ul>
      <ListPagination v-model="legacyPages.page.value" :total="legacyPages.total.value" :page-size="legacyPages.pageSize" label="Legacy field pages" />
    </section>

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
      <p>{{ labels.migrationReview }}</p>
      <div v-if="canMigrate" class="buttons">
        <Btn variant="submit" :loading="migrate.pending.value" @click="runMigration">
          {{ etherFields.length ? labels.migrateFields : labels.uninstall }}
        </Btn>
      </div>
      <p v-else class="warning with-icon">
        {{ labels.migrateInDev }}
      </p>
    </Modal>
  </div>
</template>

<style scoped>
.seoScreen {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1.5rem;
}

.heading,
.noticeRow,
.fieldList li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 1rem;
}

.heading {
  justify-content: space-between;
  margin-block-end: 0.5rem;
}

.heading h3,
.noticeRow p {
  margin: 0;
}

.fieldList,
.empty {
  margin: 0;
  padding: 0.75rem 1rem;
  border: 1px solid var(--hairline-color);
  border-radius: var(--radius-md, 6px);
}

.fieldList li + li {
  padding-block-start: 0.5rem;
  margin-block-start: 0.5rem;
  border-block-start: 1px solid var(--hairline-color);
}

.tableRegion {
  overflow-x: auto;
}

.ruleNames {
  margin-inline-start: 0.5rem;
}
</style>
