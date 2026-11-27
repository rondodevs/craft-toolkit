/**
 * The CP's one channel with the page in Live Preview's iframe (the other end: layer-craft's
 * plugins/preview.ts). Messages are `{ source: 'craft-toolkit', type, … }`, the contract in
 * plans/block-preview.md ("Protocol"). Only messages from the active Live Preview's iframe are
 * handled, so no origin is configured: anything else on `message` (extensions, other frames) is ignored.
 */

const SOURCE = 'craft-toolkit'

interface ToolkitMessage {
  source: typeof SOURCE
  type: string
  [key: string]: unknown
}

type Handler = (message: ToolkitMessage, preview: CraftPreview, page: Window) => void

const handlers = new Map<string, Handler>()
// The protocol version each page announced in `preview:ready`
const versions = new WeakMap<object, number>()
let listening = false

function isToolkitMessage(data: unknown): data is ToolkitMessage {
  const message = data as { source?: unknown, type?: unknown } | null
  return typeof message === 'object' && message !== null && message.source === SOURCE && typeof message.type === 'string'
}

/** The Live Preview whose iframe is `page` */
function previewOf(page: MessageEventSource | null): CraftPreview | undefined {
  return Craft.Preview?.instances?.find(preview => preview.isActive && preview.$iframe?.[0]?.contentWindow === page)
}

function listen() {
  if (listening)
    return
  listening = true

  window.addEventListener('message', (event) => {
    const preview = previewOf(event.source)
    if (!preview || !isToolkitMessage(event.data))
      return

    const page = event.source as Window
    if (event.data.type === 'preview:ready')
      versions.set(page, Number(event.data.version) || 1)

    handlers.get(event.data.type)?.(event.data, preview, page)
  })
}

/** Handles one type of message from the page (one handler per type) */
export function onPreviewMessage(type: string, handler: Handler) {
  handlers.set(type, handler)
  listen()
}

export function postToPage(page: Window, type: string, data: Record<string, unknown> = {}) {
  page.postMessage({ source: SOURCE, type, ...data }, '*')
}

/** The protocol the page announced: 0 for a page that never did (not on layer-craft, or an older one) */
export function frontendVersion(page: Window | null | undefined): number {
  return page ? versions.get(page) ?? 0 : 0
}
