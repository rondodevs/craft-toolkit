// The parts of Craft's CP JavaScript the toolkit uses

interface CraftActionResponse<T> {
  data: T
}

interface CraftElementSelection {
  id: number
  label: string
  url?: string
  $element: unknown
}

interface CraftElementSelectorSettings {
  sources?: string[]
  criteria?: Record<string, unknown>
  multiSelect?: boolean
  onSelect: (elements: CraftElementSelection[]) => void
}

interface CraftGlobal {
  sendActionRequest: <T = unknown>(
    method: 'GET' | 'POST',
    action: string,
    options?: { data?: unknown, params?: Record<string, unknown> },
  ) => Promise<CraftActionResponse<T>>
  createElementSelectorModal: (elementType: string, settings: CraftElementSelectorSettings) => unknown
  cp?: {
    displaySuccess: (message: string) => void
    displayError: (message: string) => void
    displayNotice?: (message: string) => void
    runQueue?: () => void
  }
  /** Live Preview: one instance per element editor that opened it */
  Preview?: {
    instances?: CraftPreview[]
  }
}

interface CraftPreview {
  isActive: boolean
  $iframe?: { 0?: HTMLIFrameElement }
  $editorContainer?: { 0?: HTMLElement }
}

/** Craft's jQuery: `data('entry')` of a `.matrixblock` is its Craft.MatrixInput entry */
declare function jQuery(el: Element): { data: (key: string) => { expand?: () => void } | undefined }

interface GarnishGlobal {
  on: (target: unknown, event: string, handler: (event: any) => void) => void
}

declare const Craft: CraftGlobal
declare const Garnish: GarnishGlobal
