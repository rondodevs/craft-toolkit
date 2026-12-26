<script setup lang="ts">
import type { Component } from 'vue'
import type { NavItem } from '~/components/organisms/ToolkitNav.vue'
import { sectionHeadingLevelKey } from '~/utils/headings'

interface SectionTab {
  id: string
  label: string
  url: string
}

interface ScreenData {
  section: string
  navId: string
  title: string
  tabs: SectionTab[]
  props: Record<string, unknown>
}

export interface ToolkitScreenProps extends ScreenData {
  nav: NavItem[]
  helpInHeader?: boolean
}

const props = defineProps<ToolkitScreenProps>()

// Toolkit screens have their own h2 (the section's name); sidebar pages only have Craft's h1
provide(sectionHeadingLevelKey, props.nav.length ? 3 : 2)

const screens: Record<string, () => Promise<{ default: Component }>> = {
  'health': () => import('./screens/HealthScreen.vue'),
  'site-config': () => import('./screens/SiteConfigScreen.vue'),
  'frontend': () => import('./screens/FrontendScreen.vue'),
  'kv-cache': () => import('./screens/KvCacheScreen.vue'),
  'cloudflare': () => import('./screens/CloudflareScreen.vue'),
  'static-labels': () => import('./screens/StaticLabelsScreen/StaticLabelsScreen.vue'),
  'uploads': () => import('./screens/UploadsScreen.vue'),
  'average-color': () => import('./screens/AverageColorScreen.vue'),
  'block-presets': () => import('./screens/BlockPresetsScreen.vue'),
  'block-preview': () => import('./screens/BlockPreviewScreen.vue'),
  'redirect': () => import('./screens/RedirectScreen.vue'),
  'redirects': () => import('./screens/RedirectsScreen/RedirectsScreen.vue'),
  'org-schema': () => import('./screens/OrgSchemaScreen/OrgSchemaScreen.vue'),
  'seo': () => import('./screens/SeoScreen/SeoScreen.vue'),
  'streaming-video': () => import('./screens/StreamingVideoScreen.vue'),
  'unused-assets': () => import('./screens/UnusedAssetsScreen.vue'),
  'advanced': () => import('./screens/AdvancedScreen.vue'),
}

const page = shallowRef<ScreenData>(props)
const screen = shallowRef<Component>(defineAsyncComponent(screens[props.section]!))
const icon = computed(() => props.nav.find(item => item.id === page.value.navId)?.iconSvg ?? null)
const loading = ref(false)
const navigationRoot = useTemplateRef<HTMLElement>('navigationRoot')
let currentUrl = window.location.href
let request: AbortController | undefined

function updateSidebar(navId: string) {
  const active = props.nav.find(item => item.id === navId)

  for (const link of document.querySelectorAll<HTMLAnchorElement>('#nav-toolkit-subnav a[href]')) {
    const selected = active && link.href === new URL(active.url, currentUrl).href
    link.classList.toggle('sel', Boolean(selected))
    link.closest('.nav-item')?.classList.toggle('sel', Boolean(selected))
    if (selected)
      link.setAttribute('aria-current', 'page')
    else
      link.removeAttribute('aria-current')
  }
}

async function navigate(url: string, push: boolean) {
  request?.abort()

  if (url.split('#')[0] === currentUrl.split('#')[0]) {
    loading.value = false
    return
  }

  const controller = new AbortController()
  request = controller
  loading.value = true

  try {
    const response = await fetch(url, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: controller.signal,
    })

    if (!response.ok)
      throw new Error('Toolkit screen request failed')

    const data: ScreenData = await response.json()
    const component = await screens[data.section]!()

    if (controller.signal.aborted)
      return

    if (push)
      history.pushState(null, '', response.redirected ? response.url : url)

    currentUrl = window.location.href
    page.value = data
    screen.value = component.default
    updateSidebar(data.navId)
  }
  catch {
    if (!controller.signal.aborted)
      window.location.assign(url)
  }
  finally {
    if (request === controller) {
      request = undefined
      loading.value = false
    }
  }
}

function followLink(event: MouseEvent) {
  if (!props.nav.length || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)
    return

  const link = event.target instanceof Element
    ? event.target.closest<HTMLAnchorElement>('a[href]')
    : null

  if (!link || link.target || link.origin !== window.location.origin)
    return

  if (!(navigationRoot.value?.contains(link) && link.closest('[data-toolkit-navigation]'))
    && !link.closest('#nav-toolkit-subnav')
    && link.id !== 'nav-toolkit-link') {
    return
  }

  event.preventDefault()
  void navigate(link.href, true)
}

function saveProps(data: ScreenData['props']) {
  page.value = { ...page.value, props: data }
}

useEventListener(document, 'click', followLink)
useEventListener(window, 'popstate', () => {
  if (props.nav.length)
    void navigate(window.location.href, false)
})
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <div ref="navigationRoot" class="toolkitScreen">
    <ToolkitNav v-if="nav.length" data-toolkit-navigation :items="nav" :active="page.navId" />
    <div class="sectionContent toolkitScreenBody" :aria-busy="loading">
      <div v-if="nav.length || !helpInHeader" class="sectionHeader">
        <div v-if="nav.length" class="sectionHeading">
          <RawIcon :svg="icon" class=":uno: text-gray-500 size-5" />
          <h2>{{ page.title }}</h2>
        </div>
        <ToolkitHelp class="helpButton" :section="page.section" :title="page.title" />
      </div>
      <nav v-if="page.tabs.length" data-toolkit-navigation class="toolkitTabs sectionTabs" :aria-label="t('{section} sections', { section: page.title })">
        <a
          v-for="tab in page.tabs"
          :key="tab.id"
          :href="tab.url"
          class="toolkitTab"
          :aria-current="tab.id === page.section ? 'page' : undefined"
        >
          {{ tab.label }}
        </a>
      </nav>
      <component :is="screen" :key="page.section" v-bind="page.props" @saved="saveProps" />
    </div>
  </div>
</template>

<style scoped>
.sectionHeader {
  display: flex;
  align-items: center;
  gap: var(--tk-space-3);
}

.helpButton {
  margin-inline-start: auto;
}

.sectionHeading {
  display: flex;
  align-items: center;
  gap: var(--tk-space-2);
}

.sectionHeading > h2 {
  margin: 0;
}
</style>
