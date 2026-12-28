import type { Component } from 'vue'
import { createApp, h, nextTick } from 'vue'
import { islandFormKey } from './composables/useSeoField'
import { loadTranslations } from './utils/i18n'

// The PHP side renders `<div data-tk-app="name" data-props="{…}">` (Island::render)
const islands: Record<string, () => Promise<{ default: Component }>> = {
  'help': () => import('./components/organisms/ToolkitHelp/ToolkitHelp.vue'),
  'screen': () => import('./components/templates/ToolkitScreen.vue'),
  'purge-caches': () => import('./components/templates/screens/AdvancedScreen.vue'),
  'seo-field': () => import('./components/templates/SeoFieldInput.vue'),
  'seo-sidebar': () => import('./components/templates/SeoSidebarPreview.vue'),
  'org-schema-field': () => import('./components/organisms/SchemaPiecesInput.vue'),
  'streaming-video': () => import('./components/templates/StreamingVideoBlock.vue'),
  'hls-preview': () => import('./components/templates/HlsPreview.vue'),
  'email-link': () => import('./components/templates/EmailLinkMessage.vue'),
  'block-presets': () => import('./components/templates/BlockPresetsButton.vue'),
}

let count = 0

/**
 * Craft keeps each form's serialized value from page load (`initialSerializedValue`) to warn about
 * unsaved changes and to post only what changed. An island adds its inputs after that: a form
 * that was clean before the island mounted is clean after it too.
 */
async function keepFormsClean(el: HTMLElement, mount: () => void) {
  const $ = (window as any).jQuery

  const forms = $
    ? $(el).parents('form').toArray().map((form: HTMLFormElement) => {
        const $form = $(form)
        const serialize = $form.data('serializer') || (() => $form.serialize())

        return { $form, serialize, clean: $form.data('initialSerializedValue') === serialize() }
      })
    : []

  mount()
  await nextTick()

  for (const { $form, serialize, clean } of forms) {
    if (clean)
      $form.data('initialSerializedValue', serialize())
  }
}

export async function mountIsland(el: HTMLElement): Promise<() => void> {
  const load = islands[el.dataset.tkApp ?? '']

  // One app per element: a second mount would replace the first one's DOM under it
  if (!load || (el as HTMLElement & { __vue_app__?: unknown }).__vue_app__)
    return () => {}

  // Before the component: its module-level labels are translated when it's imported
  await loadTranslations()
  const { default: component } = await load()
  const props = JSON.parse(el.dataset.props || '{}')
  const app = createApp({ render: () => h(component, props) })

  // Ids stay unique with many islands on one page (a field in a slideout, say)
  app.config.idPrefix = `tk${++count}`
  app.provide(islandFormKey, el.closest('form'))
  await keepFormsClean(el, () => app.mount(el))

  return () => app.unmount()
}
