/**
 * Clickable blocks in Live Preview: the frontend (layer-craft's `v-craft-block`) posts `block:select`
 * when a block is clicked, and the block opens in the editor on the left: its parents and itself
 * expanded, its tab selected, scrolled to, highlighted, its first field focused.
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

const EXPAND_DURATION = 350
// Below the sticky tabs of Live Preview's editor
const SCROLL_MARGIN = '72px'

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

function isBlockSelect(data: unknown): data is BlockSelectMessage {
  const message = data as Partial<BlockSelectMessage> | null
  return typeof message === 'object'
    && message !== null
    && message.source === 'craft-toolkit'
    && message.type === 'block:select'
    && typeof message.block?.id === 'string'
}

/** The Live Preview whose iframe sent the message: any other window (an extension, an ad frame) is ignored */
function previewOf(source: MessageEventSource | null): CraftPreview | undefined {
  return Craft.Preview?.instances?.find(preview => preview.isActive && preview.$iframe?.[0]?.contentWindow === source)
}

/**
 * The block's element in the editor. In a draft, a block changed since the page was loaded has a new
 * id while the editor still shows the one it loaded with: so the id, then the canonical id, then the uid.
 */
function findBlock(root: HTMLElement, block: BlockData): HTMLElement | null {
  const find = (attribute: string, value: string | number | null) => {
    if (value === null || value === '') {
      return null
    }
    const found = [...root.querySelectorAll<HTMLElement>(`.matrixblock[${attribute}="${CSS.escape(String(value))}"]`)]
    return found.find(el => isReachable(el, root)) ?? found[0] ?? null
  }

  return find('data-id', block.id)
    ?? find('data-id', block.canonicalId)
    ?? find('data-uid', block.uid)
}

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

function select(preview: CraftPreview, message: BlockSelectMessage) {
  const root = preview.$editorContainer?.[0] ?? document.body
  const el = findBlock(root, message.block)

  if (!el) {
    // A block added on the frontend side only, or the editor not reloaded since the block was created
    Craft.cp?.displayNotice?.('This block isn’t in the editor. Reload the page to see it.')
    return
  }

  const opened = reveal(el)

  setTimeout(() => {
    el.style.scrollMarginTop = SCROLL_MARGIN
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    el.animate(
      [{ boxShadow: '0 0 0 3px var(--blue-500, #2563eb)' }, { boxShadow: '0 0 0 3px transparent' }],
      { duration: 1400, easing: 'ease-out' },
    )
    firstField(el)?.focus({ preventScroll: true })
  }, opened ? EXPAND_DURATION : 0)
}

export function initBlockPreview() {
  if (typeof Craft === 'undefined' || !Craft.Preview) {
    return
  }

  window.addEventListener('message', (event) => {
    if (!isBlockSelect(event.data)) {
      return
    }

    const preview = previewOf(event.source)
    if (preview) {
      select(preview, event.data)
    }
  })
}
