/**
 * Inserting a block preset is Craft's own paste (verified on Craft 5.12, plans/block-preview.md,
 * "Presets"): the preset's blocks go in Craft's clipboard for a moment, the field pastes them
 * (duplication into the draft, rendering, focus), and the clipboard is put back as the editor left
 * it. A Matrix field is a `Craft.MatrixInput` in inline mode and a `Craft.NestedElementManager` in
 * cards mode: same steps, different names, both behind `NestedInput`. Everything that touches
 * Craft's Matrix JavaScript is in this file, to switch it in one place for Craft 6.
 */

/** A block in the format of Craft's clipboard (`copiedElements`), as the Toolkit's action returns it */
export interface ClipboardItem {
  type: string
  id: number
  draftId: null
  revisionId: null
  fieldId: number
  ownerId: number
  siteId: number
  data: { entryTypeId: number }
}

export interface BlockPreset {
  id: number
  title: string
  group: string
  screenshot: string | null
  editUrl: string | null
  blockTypes: string[]
  items: ClipboardItem[]
}

/** A Matrix field's input, whatever its view mode */
export interface NestedInput {
  mode: 'blocks' | 'cards'
  /** Craft's button row, where "New block" is */
  buttons: HTMLElement | null
  /** Craft's own check: the field's entry types and maximum */
  canPaste: (items: ClipboardItem[]) => boolean
  /** Craft's Paste button follows the clipboard: paste works on it, so it must exist */
  refreshPasteButton: (items: unknown[]) => void
  /** That button, once Craft has created it */
  pasteButton: () => HTMLElement | null
  paste: () => Promise<void>
  /** The blocks (inline) or cards, in order */
  blocks: () => HTMLElement[]
}

/** The input of a Matrix field, from the id of its container; null until Craft has set it up */
export function nestedInputOf(inputId: string): NestedInput | null {
  const root = document.getElementById(inputId)
  if (!root)
    return null

  const matrix = jQuery(root).data('matrix')
  if (matrix) {
    return {
      mode: 'blocks',
      buttons: root.querySelector<HTMLElement>(':scope > .buttons'),
      canPaste: items => matrix.canPaste(items),
      refreshPasteButton: items => matrix.updatePasteBtn(items),
      pasteButton: () => matrix.$pasteBtn?.[0] ?? null,
      paste: () => matrix.pasteEntries(null),
      blocks: () => [...(matrix.$entriesContainer[0]?.children ?? [])] as HTMLElement[],
    }
  }

  // Cards: the manager is on an element inside the field's container
  const managerEl = [root, ...root.querySelectorAll<HTMLElement>('.nested-element-cards')]
    .find(el => jQuery(el).data('nestedElementManager'))
  const manager = managerEl ? jQuery(managerEl).data('nestedElementManager') : undefined
  if (!manager)
    return null

  return {
    mode: 'cards',
    buttons: manager.$btnContainer?.[0] ?? null,
    canPaste: items => manager.canPaste(items),
    refreshPasteButton: items => manager.updatePasteButton(items),
    pasteButton: () => manager.$pasteBtn?.[0] ?? null,
    paste: () => manager.pasteElements(),
    blocks: () => [...root.querySelectorAll<HTMLElement>('.element.card')],
  }
}

/**
 * Pastes the preset's blocks at the end of the field and returns the new blocks' (or cards')
 * elements. Craft's clipboard is restored whatever happens.
 *
 * Craft's paste shows itself on the way: its Paste button (which it needs, to mark it loading) and
 * its "pasted" toast. Neither is the editor's doing here: the button is created hidden, in the same
 * task, so it's never painted, and the toast is left out (the caller says what was added).
 */
export async function insertPreset(input: NestedInput, items: ClipboardItem[]): Promise<HTMLElement[]> {
  const saved = Craft.getLocalStorage<unknown[]>('copiedElements')
  const existing = new Set(input.blocks())
  const displaySuccess = Craft.cp?.displaySuccess

  Craft.setLocalStorage('copiedElements', items)
  input.refreshPasteButton(items)
  input.pasteButton()?.classList.add('hidden')
  if (Craft.cp)
    Craft.cp.displaySuccess = () => {}

  try {
    await input.paste()
  }
  finally {
    if (Craft.cp && displaySuccess)
      Craft.cp.displaySuccess = displaySuccess

    if (saved)
      Craft.setLocalStorage('copiedElements', saved)
    else
      Craft.removeLocalStorage('copiedElements')

    // As Craft leaves it: shown only when what the editor had copied can go in this field
    input.refreshPasteButton(saved ?? [])
  }

  return input.blocks().filter(el => !existing.has(el))
}
