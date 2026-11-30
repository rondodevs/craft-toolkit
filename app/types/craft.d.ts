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
  getLocalStorage: <T = any>(key: string) => T | undefined
  /** Renders the element's cards and chips on the page again */
  refreshElementInstances?: (id: number) => void
  setLocalStorage: (key: string, value: unknown) => void
  removeLocalStorage: (key: string) => void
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
  _activeTarget?: () => { url?: string, refresh?: boolean } | null
  isActive: boolean
  $iframe?: { 0?: HTMLIFrameElement }
  $editorContainer?: { 0?: HTMLElement }
}

/** The parts of `Craft.MatrixInput` (Matrix in inline mode) the Toolkit uses */
interface CraftMatrixInput {
  canPaste: (items: unknown[]) => boolean
  updatePasteBtn: (items?: unknown[]) => void
  /** Created by updatePasteBtn the first time something can be pasted */
  $pasteBtn?: { 0?: HTMLElement }
  pasteEntries: (insertBefore?: unknown) => Promise<void>
  $entriesContainer: { 0?: HTMLElement }
}

/** The parts of `Craft.NestedElementManager` (Matrix in cards mode) the Toolkit uses */
interface CraftNestedElementManager {
  canPaste: (items: unknown[]) => boolean
  updatePasteButton: (items?: unknown[]) => void
  /** Created by updatePasteButton the first time something can be pasted */
  $pasteBtn?: { 0?: HTMLElement }
  pasteElements: () => Promise<void>
  /** Opens a card in its slideout */
  createElementEditor: (card: unknown) => void
  $btnContainer?: { 0?: HTMLElement }
}

/**
 * Craft's jQuery: `data('entry')` of a `.matrixblock` is its Craft.MatrixInput entry, `data('matrix')`
 * of an inline Matrix field its Craft.MatrixInput, `data('nestedElementManager')` of a cards-mode
 * field's `.nested-element-cards` its Craft.NestedElementManager
 */
interface CraftJQuery {
  data: ((key: 'entry') => { expand?: () => void } | undefined)
    & ((key: 'matrix') => CraftMatrixInput | undefined)
    & ((key: 'nestedElementManager') => CraftNestedElementManager | undefined)
    & ((key: 'slideout') => CraftElementEditorSlideout | undefined)
}

declare function jQuery(el: Element): CraftJQuery

interface GarnishGlobal {
  on: (target: unknown, event: string, handler: (event: any) => void) => void
}

/** An element editor in a slideout (`jQuery(el).data('slideout')`): a card opened from Live Preview */
interface CraftElementEditorSlideout {
  /** The `.slideout` element */
  $container: { 0: HTMLElement }
  close: () => void
  elementEditor?: {
    settings: {
      elementId: number
      canonicalId: number
      draftId: number | null
      isProvisionalDraft: boolean
      fieldId: number | null
      ownerId: number | null
      siteId: number
    }
  }
}

declare const Craft: CraftGlobal
declare const Garnish: GarnishGlobal
