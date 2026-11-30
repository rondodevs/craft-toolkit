import { initBlockPreview } from './utils/blockPreview'
import { initLivePreview } from './utils/livePreview'
// Before UnoCSS: its utilities override these Craft 6 defaults
import './styles/craft6-compat.css'
import './styles/toolkit-ui.css'
import 'virtual:uno.css'

// Loaded on every CP page: Vue and each island come in only where the page has one

interface IslandState {
  unmount?: () => void
  /**
   * Mounting is async (code and translations load first): Craft may take the island away and put
   * it back meanwhile, and a second mount on the same element breaks the first one's DOM
   */
  mounting: boolean
  left: boolean
}

const islands = new WeakMap<HTMLElement, IslandState>()

async function mount(el: HTMLElement) {
  const current = islands.get(el)
  if (current) {
    // Already mounted or mounting: back on the page, it stays
    current.left = false
    return
  }

  const state: IslandState = { mounting: true, left: false }
  islands.set(el, state)
  const { mountIsland } = await import('./islands')

  // Closed (a slideout, say) while its code was loading
  state.unmount = el.isConnected && !state.left ? await mountIsland(el) : () => {}
  state.mounting = false

  if (state.left || !el.isConnected)
    unmount(el)
}

function unmount(el: HTMLElement) {
  islands.get(el)?.unmount?.()
  islands.delete(el)
}

function mountAll(root: ParentNode) {
  root.querySelectorAll<HTMLElement>('[data-tk-app]').forEach(mount)
}

// Craft moves nodes around (remove, then insert again): only an island that left the page goes,
// and one still mounting goes when its mount ends
function unmountAll(node: HTMLElement) {
  for (const el of [node, ...node.querySelectorAll<HTMLElement>('[data-tk-app]')]) {
    const state = islands.get(el)
    if (el.isConnected || !state)
      continue

    if (state.mounting)
      state.left = true
    else
      unmount(el)
  }
}

// Slideouts, element editors and modals add islands after load, and take them away on close
new MutationObserver((mutations) => {
  for (const mutation of mutations) {
    mutation.removedNodes.forEach(node => node instanceof HTMLElement && unmountAll(node))
    mutation.addedNodes.forEach(node => node instanceof HTMLElement && mountAll(node.parentNode ?? node))
  }
}).observe(document.body, { childList: true, subtree: true })

mountAll(document)
initLivePreview()
initBlockPreview()
