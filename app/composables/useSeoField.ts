import type { InjectionKey, Ref } from 'vue'
import type { SelectOption } from '~/components/atoms/SelectInput.vue'
import type { SeoPreviewValues } from '~/components/organisms/SeoSocialPreviews.vue'

/** What the SEO field shares with its box in the element's sidebar */
export interface SeoFieldShared {
  previews: Ref<SeoPreviewValues>
  /** Robots and canonical: in the sidebar when it's there, in the field otherwise */
  search: {
    name: string
    defaultRobots: string[]
    robotsOptions: SelectOption[]
    robots: Ref<string[]>
    canonical: Ref<string>
  }
}

interface SeoFieldScope {
  fields: Map<string, SeoFieldShared>
  sidebarHosts: Set<string>
}

/** The form an island is in, provided by `mountIsland()` */
export const islandFormKey: InjectionKey<HTMLFormElement | null> = Symbol('islandForm')

const scopes = new WeakMap<object, SeoFieldScope>()

/**
 * Shared by the islands of one form, not of the page: Live Preview edits the same element in its own
 * form, on top of the page's. Shared between the two, the page's sidebar box takes the preview's
 * input names, Craft sees unsaved changes in the page, and its warning stops the reload after a save.
 */
function useSeoFieldScope(): SeoFieldScope {
  const owner = inject(islandFormKey, null) ?? document
  let scope = scopes.get(owner)

  if (!scope) {
    scope = { fields: shallowReactive(new Map()), sidebarHosts: shallowReactive(new Set()) }
    scopes.set(owner, scope)
  }

  return scope
}

/**
 * The key ties an element's SEO field to its sidebar box: element, site and
 * field handle (SeoField::previewKey()), so nested entries don't mix them up.
 */
export function provideSeoField(key: string, shared: SeoFieldShared) {
  const { fields, sidebarHosts } = useSeoFieldScope()

  fields.set(key, shared)
  onScopeDispose(() => {
    if (fields.get(key) === shared)
      fields.delete(key)
  })

  return { inSidebar: computed(() => sidebarHosts.has(key)) }
}

/** The sidebar box: takes over the robots and canonical inputs while it's on the page */
export function useSeoSidebar(key: string) {
  const { fields, sidebarHosts } = useSeoFieldScope()

  sidebarHosts.add(key)
  onScopeDispose(() => sidebarHosts.delete(key))

  return computed(() => fields.get(key) ?? null)
}
