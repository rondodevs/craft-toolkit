import { frontendVersion, postToPage } from './previewChannel'

/**
 * Live Preview on the frontend: Craft reloads the iframe on every change, unless the preview target
 * doesn't ask for it; then the frontend refetches its data (layer-craft's plugins/preview.ts) when told
 * `entry:live-preview:updated`, without a reload.
 *
 * The first change of an entry is the exception: it creates the entry's draft, the iframe's token
 * shows the entry without it, and Craft reloads the iframe with a new token
 * (`Preview.updateIframe()`, when `elementEditor.settings.draftId` changes). With a page that takes
 * a new token (layer-craft, protocol 2: `preview:token`), the Toolkit sends it the draft's token
 * instead, and Craft only posts `entry:live-preview:updated`. Craft internals used here: the
 * `updateIframe()` method, its `draftId`, `_activeTarget()`, `elementEditor.getTokenizedPreviewUrl()`
 * (Craft 5.12; check them on each Craft update, plans/block-preview.md).
 */
export function initLivePreview() {
  if (typeof Garnish === 'undefined' || !Craft.Preview)
    return

  Garnish.on(Craft.Preview, 'beforeUpdateIframe', (event) => {
    if (!event.refresh)
      event.target.$iframe[0].contentWindow.postMessage('entry:live-preview:updated', event.previewTarget.url)
  })

  keepIframeOnFirstChange()
}

/** Craft's token param (`tokenParam`), or the Live Preview one */
function tokenOf(url: string): string | null {
  const params = new URL(url, window.location.href).searchParams
  return params.get((Craft as { tokenParam?: string }).tokenParam || 'token') || params.get('x-craft-live-preview')
}

function keepIframeOnFirstChange() {
  const proto = (Craft.Preview as { prototype?: any }).prototype
  const original = proto?.updateIframe
  if (typeof original !== 'function')
    return

  proto.updateIframe = function (this: any, resetScroll?: boolean, refresh?: boolean) {
    const draftId = this.elementEditor?.settings?.draftId
    const page: Window | null | undefined = this.$iframe?.[0]?.contentWindow
    const target = typeof this._activeTarget === 'function' ? this._activeTarget() : null

    const firstDraft = this.isActive
      && this.iframeLoaded
      && page
      && !resetScroll
      && refresh !== true
      && draftId
      && this.draftId !== draftId
      // A target that reloads on every change keeps Craft's reload
      && target?.url
      && !target.refresh
      && frontendVersion(page, target.url) >= 2

    if (!firstDraft)
      return original.call(this, resetScroll, refresh)

    // Craft compares it to the editor's to decide on a reload: equal, it keeps the iframe
    this.draftId = draftId

    this.elementEditor.getTokenizedPreviewUrl(target.url, 'x-craft-live-preview').then(
      (url: string) => {
        const token = tokenOf(url)
        if (this._activeTarget()?.url !== target.url || this.$iframe?.[0]?.contentWindow !== page)
          return

        if (token)
          postToPage(page, target.url, 'preview:token', { token })

        // Posts `entry:live-preview:updated` after the token: the page refetches with it
        original.call(this, resetScroll, token ? refresh : true)
      },
      () => {
        // No token: Craft's own reload
        this.draftId = null
        original.call(this, resetScroll, true)
      },
    )
  }
}
