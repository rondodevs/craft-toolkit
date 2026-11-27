/**
 * Clickable blocks in Live Preview: the frontend (layer-craft's `v-craft-block`) posts `block:select`
 * when a block is clicked, and the block opens in the editor on the left. Inline Matrix: its parents
 * and itself expanded, its tab selected, scrolled to, highlighted, its first field focused. Cards
 * Matrix: the card opens in its slideout, and a block nested in it is found there the same way.
 * Settings from Toolkit → Block Preview (`window.toolkitBlockPreview`, BlockPreviewService).
 *
 * The messages are the contract with layer-craft (plans/block-preview.md, "Protocol"). Everything
 * that reads Craft's Live Preview and Matrix markup is in this file, to switch it in one place for
 * Craft 6.
 */

interface BlockData {
  id: string
  canonicalId: number | null
  uid: string | null
  type: string | null
}

interface BlockSelectMessage {
  source: 'craft-toolkit'
  type: 'block:select'
  block: BlockData
  ancestors: BlockData[]
}

interface BlockPreviewSettings {
  enabled: boolean
  focusField: boolean
  highlight: boolean
  cards: 'slideout' | 'none'
}

const EXPAND_DURATION = 350
// Below the sticky tabs of Live Preview's editor
const SCROLL_MARGIN = '72px'
// How long a card's slideout can take to load its fields
const SLIDEOUT_TIMEOUT = 5000

function settings(): BlockPreviewSettings {
  return {
    enabled: true,
    focusField: true,
    highlight: true,
    cards: 'slideout',
    ...(window as { toolkitBlockPreview?: Partial<BlockPreviewSettings> }).toolkitBlockPreview,
  }
}

/** In the layout: not a field's hidden source (CKEditor's textarea) */
function isRendered(el: HTMLElement): boolean {
  return el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden'
}

/**
 * Hidden only by what reveal() opens (a collapsed block, a tab not selected): a Live Preview opened
 * twice can leave a hidden copy of the form in the editor, whose blocks have the same ids.
 */
function isReachable(el: HTMLElement, root: HTMLElement): boolean {
  for (let node = el.parentElement; node && node !== root; node = node.parentElement) {
    const opensUp = node.matches('[data-layout-tab]')
      || (node.matches('.fields') && !!node.parentElement?.matches('.matrixblock.collapsed'))

    if (!opensUp && getComputedStyle(node).display === 'none') {
      return false
    }
  }
  return true
}

function isToolkitMessage(data: unknown, type: string): boolean {
  const message = data as { source?: unknown, type?: unknown } | null
  return typeof message === 'object' && message !== null && message.source === 'craft-toolkit' && message.type === type
}

function isBlockSelect(data: unknown): data is BlockSelectMessage {
  return isToolkitMessage(data, 'block:select') && typeof (data as BlockSelectMessage).block?.id === 'string'
}

/** The Live Preview whose iframe sent the message: any other window (an extension, an ad frame) is ignored */
function previewOf(source: MessageEventSource | null): CraftPreview | undefined {
  return Craft.Preview?.instances?.find(preview => preview.isActive && preview.$iframe?.[0]?.contentWindow === source)
}

/**
 * An element of the block in the editor (`selector`: an inline block or a card). In a draft, a block
 * changed since the page was loaded has a new id while the editor still shows the one it loaded with:
 * so the id, then the canonical id, then the uid.
 */
function findIn(root: HTMLElement, selector: string, block: BlockData): HTMLElement | null {
  const find = (attribute: string, value: string | number | null) => {
    if (value === null || value === '') {
      return null
    }
    const found = [...root.querySelectorAll<HTMLElement>(`${selector}[${attribute}="${CSS.escape(String(value))}"]`)]
    return found.find(el => isReachable(el, root)) ?? found[0] ?? null
  }

  return find('data-id', block.id)
    ?? find('data-id', block.canonicalId)
    ?? find('data-uid', block.uid)
}

const findBlock = (root: HTMLElement, block: BlockData) => findIn(root, '.matrixblock', block)
const findCard = (root: HTMLElement, block: BlockData) => findIn(root, '.element.card', block)

/** Opens the layout tabs and the Matrix blocks around the element, outermost first. True when something had to open */
function reveal(el: HTMLElement): boolean {
  let changed = false

  const around = <T extends HTMLElement>(selector: string) => {
    const found: T[] = []
    for (let node = el.closest<T>(selector); node; node = node.parentElement?.closest<T>(selector) ?? null) {
      found.unshift(node)
    }
    return found
  }

  for (const tab of around('[data-layout-tab]')) {
    if (!tab.classList.contains('hidden') || !tab.id) {
      continue
    }
    // Craft's tab manager switches the tab on a click of its link
    document.querySelector<HTMLElement>(`[role="tab"][aria-controls="${CSS.escape(tab.id)}"], a[href="#${CSS.escape(tab.id)}"]`)?.click()
    changed = true
  }

  for (const block of around('.matrixblock')) {
    if (!block.classList.contains('collapsed')) {
      continue
    }
    jQuery(block).data('entry')?.expand?.()
    changed = true
  }

  return changed
}

/** The block's first field that can take the focus (not the inputs of its title bar) */
function firstField(el: HTMLElement): HTMLElement | null {
  const fields = el.querySelectorAll<HTMLElement>([
    '.fields input:not([type="hidden"]):not([disabled])',
    '.fields textarea:not([disabled])',
    '.fields select:not([disabled])',
    '.fields [contenteditable="true"]',
  ].join(', '))

  return [...fields].find(isRendered) ?? null
}

/** Expands, scrolls to, highlights and focuses an inline block */
function show(el: HTMLElement, options: BlockPreviewSettings) {
  const opened = reveal(el)

  setTimeout(() => {
    el.style.scrollMarginTop = SCROLL_MARGIN
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    if (options.highlight) {
      el.animate(
        [{ boxShadow: '0 0 0 3px var(--blue-500, #2563eb)' }, { boxShadow: '0 0 0 3px transparent' }],
        { duration: 1400, easing: 'ease-out' },
      )
    }
    if (options.focusField) {
      firstField(el)?.focus({ preventScroll: true })
    }
  }, opened ? EXPAND_DURATION : 0)
}

/** Opens a card in its slideout, as a click on it in the editor does */
function openCard(card: HTMLElement): boolean {
  const managerEl = card.closest<HTMLElement>('.nested-element-cards')
  const manager = managerEl ? jQuery(managerEl).data('nestedElementManager') : undefined
  if (!manager) {
    return false
  }
  manager.createElementEditor(jQuery(card))
  return true
}

/** Waits for `find` to return an element in the newest open slideout */
function inSlideout(find: (root: HTMLElement) => HTMLElement | null): Promise<HTMLElement | null> {
  const started = Date.now()

  return new Promise((resolve) => {
    const look = () => {
      const slideouts = [...document.querySelectorAll<HTMLElement>('.slideout-container:not(.hidden) .slideout')]
      const found = slideouts.length ? find(slideouts[slideouts.length - 1]!) : null

      if (found || Date.now() - started > SLIDEOUT_TIMEOUT) {
        resolve(found)
      }
      else {
        setTimeout(look, 100)
      }
    }
    look()
  })
}

async function select(preview: CraftPreview, message: BlockSelectMessage) {
  const options = settings()
  const root = preview.$editorContainer?.[0] ?? document.body

  const block = findBlock(root, message.block)
  if (block) {
    return show(block, options)
  }

  // Cards mode: the outermost card around the block (or the block itself) opens in its slideout,
  // where the block is an inline block (a grid's columns, say) or the slideout's own entry
  const chain = [...message.ancestors, message.block]
  const cardIndex = chain.findIndex(item => findCard(root, item))

  if (cardIndex >= 0) {
    if (options.cards === 'none' || !openCard(findCard(root, chain[cardIndex]!)!)) {
      return
    }
    if (cardIndex === chain.length - 1) {
      return // the clicked block is the card: its slideout is it
    }

    const nested = await inSlideout(slideout => findBlock(slideout, message.block))
    if (nested) {
      show(nested, options)
    }
    return
  }

  // A block added on the frontend side only, or the editor not reloaded since the block was created
  Craft.cp?.displayNotice?.('This block isn’t in the editor. Reload the page to see it.')
}

export function initBlockPreview() {
  if (typeof Craft === 'undefined' || !Craft.Preview) {
    return
  }

  window.addEventListener('message', (event) => {
    const preview = previewOf(event.source)
    if (!preview) {
      return
    }

    // The frontend outlines and selects blocks only when the Toolkit takes the clicks
    if (isToolkitMessage(event.data, 'preview:ready')) {
      (event.source as Window).postMessage({ source: 'craft-toolkit', type: 'preview:config', selectable: settings().enabled }, '*')
      return
    }

    if (isBlockSelect(event.data) && settings().enabled) {
      select(preview, event.data)
    }
  })
}
