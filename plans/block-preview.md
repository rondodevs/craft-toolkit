# Plan: block presets and a clickable Live Preview

Multi-PR plan across repos. Agents (and people) picking this up: read this file first, then the
repo's `AGENTS.md`, and update the **Status** section in the same commit as the work. The frontend
half lives in `nuxt-layers/plans/block-preview.md`: the **Protocol** section is the contract
between the two and must be the same in both files. Remove both files when the last PR is merged.

| Repo                                   | Part                                                                                                                               |
| -------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `craft-toolkit` (this repo)            | CP side: the presets button and modal, the endpoint that inserts a preset, the listener that focuses a block when the preview asks |
| `nuxt-layers` → `packages/layer-craft` | Frontend side: marks blocks in the DOM, hover outline and click in Live Preview, `postMessage` to Craft                            |
| `cms-starter`                          | Example config the projects start from (blocks field, presets section)                                                             |

## Goals

1. **Presets.** Next to Craft's "New block" button of a Matrix field, an "Add preset" button opens
   a modal with a grid of screenshots. Clicking one inserts its blocks (one or more, nested
   included) where the editor is.
2. **Clickable preview.** In Live Preview, hovering a block on the frontend outlines it; clicking it
   opens exactly that block in Craft's editor on the left (parents expanded, scrolled to, focused).
3. **(Later) The other way round.** Focusing a block in the editor scrolls the preview to it; the
   preview keeps its scroll position across refreshes.

## Decisions

- **Craft 5 first.** Built and tested on Craft 5 (playground on 5.12). Craft 6 comes after, through
  `support/Compat.php` like the rest of the Toolkit: don't use Craft 6 APIs now, and don't add
  anything that blocks them later (keep DOM lookups and Craft JS calls in one module).
- **Presets are entries of a hidden section**, not JSON in a table or a config file. A preset entry has
  the same Matrix field as the pages, a screenshot (asset) and a group. Editors build presets with
  Craft's own UI, so nested blocks, assets and links need no serialization. Inserting a preset
  duplicates its nested entries into the entry being edited.
- **Matrix in inline mode (`viewMode: blocks`).** The block opens inline on the left, not in a
  slideout. Cards mode is not a target; at most a fallback later.
- **Presets on top-level Matrix fields only** (chosen in the Toolkit's settings, e.g. `blocks`). A
  preset can hold a whole grid with its columns, so nested fields don't need their own.
- **Preset screenshots are uploaded by hand for now** (an image in the preset's screenshot field).
  Making them automatic is decided later: see "Screenshots: options for later". Constraints set by
  the maintainers: no extra browser anywhere (no Playwright, no Chromium in craft-php or in the
  Nuxt build), and Craft asks the frontend, the frontend never pushes.

## Block identity (verified on Craft 5.12)

What the preview knows about a block and what the CP has in its DOM can differ, so the preview sends
everything and the CP looks the block up in a fixed order.

- GraphQL: Matrix fields are unions, so the block fields are read with `... on EntryInterface`:
  `id`, `canonicalId`, `uid`, `typeHandle` (layer fragment `CraftBlock`).
- CP DOM, inline mode: each block is `.matrixblock` with `data-id`, `data-uid`, `data-owner-id`,
  `data-type`; Craft keeps the `Craft.MatrixInput` entry object in `$block.data('entry')` (`expand()`).
- Drafts (`NestedElementManager::duplicateNestedElements`): in a draft, blocks nobody changed stay
  shared with the canonical entry (same id). A block changed in the draft is duplicated with a new
  id and `canonicalId` = the original. The CP DOM keeps the id the page was loaded with.
- **Lookup order in the CP: `data-id = id`, then `data-id = canonicalId`, then `data-uid = uid`.**
  Confirmed in the browser with a provisional draft.
- A Live Preview closed and opened again can leave a hidden copy of the form, with the same block
  ids: the CP searches the active preview's `$editorContainer` and skips blocks hidden by anything
  other than a collapsed block or a tab (`isReachable`).

## Protocol (`window.postMessage`)

Every message is an object with `source: 'craft-toolkit'` and a `type`. Anything else is ignored.
Craft's existing string message `entry:live-preview:updated` (refresh without reload) stays as it is.

Preview → CP:

```ts
// Sent once the page is ready in Live Preview: the CP knows this frontend supports it
const ready = { source: 'craft-toolkit', type: 'preview:ready', version: 2 } // 2: takes preview:token

// A click on a block. `ancestors`: outermost first (blockGrid → columnBlocks), without the block itself
const select = {
  source: 'craft-toolkit',
  type: 'block:select',
  block: { id: '8', canonicalId: 8, uid: '76a37a28-…', type: 'columnBlockText' },
  ancestors: [
    { id: '4', canonicalId: 4, uid: '0a84a904-…', type: 'blockGrid' },
    { id: '7', canonicalId: 7, uid: 'f95d7b36-…', type: 'columnBlocks' },
  ],
}
```

CP → preview, the answer to `preview:ready` (Toolkit → Blocks → Block Preview; a CP that doesn't answer leaves
blocks selectable):

```ts
const config = { source: 'craft-toolkit', type: 'preview:config', selectable: true }
```

CP → preview, on the entry's first change in Live Preview, when the page announced protocol 2: the
draft's token, instead of Craft reloading the iframe (then Craft's own `entry:live-preview:updated`):

```ts
const token = { source: 'craft-toolkit', type: 'preview:token', token: '…' }
```

CP → preview (goal 3, not built yet):

```ts
const highlight = { source: 'craft-toolkit', type: 'block:highlight', id: '8' }
```

Preset page → CP (step 3b), from the hidden iframe of `/__preset/<id>?…&x-craft-preset-capture=1`:

```ts
const captured = {
  source: 'craft-toolkit',
  type: 'preset:captured',
  id: '42', // the preset entry
  image: 'data:image/webp;base64,…', // snapdom, the page's root element
  width: 1440,
  height: 980,
}
// or, when the page couldn't render or capture the preset
const failed = { source: 'craft-toolkit', type: 'preset:failed', id: '42', error: 'message' }
```

Security: the CP only accepts a message whose `event.source` is the `contentWindow` of the current
Live Preview iframe (`Craft.Preview` instance), so no origin needs configuring. The data are block
ids, nothing secret.

## Frontend API (layer-craft)

- Fragment `CraftBlock on EntryInterface { id canonicalId uid typeHandle }`, spread on every block
  the project renders.
- Directive `v-craft-block="block"` on the root element of a block component. Outside a preview it
  renders nothing (also in SSR, through `getSSRProps`). In preview it adds `data-craft-block`
  (id), `data-craft-block-canonical`, `data-craft-block-uid` and `data-craft-block-type`.
- A client plugin, active only with `x-craft-live-preview` and inside an iframe: one delegated
  listener on `document`, an outline and the block type's label on hover, and a click that selects
  the innermost block (`closest('[data-craft-block]')`), prevents the default and posts `block:select`.
  **Alt/⌥ + click** passes the click through (links, buttons).

## CP side (craft-toolkit)

- `app/utils/blockPreview.ts`, started from `app/main.ts` next to `initLivePreview()`. It keeps the
  current `Craft.Preview` instance (Garnish events), listens to `message`, and on `block:select`:
  finds the block (lookup order above), expands every `.matrixblock` around it, switches to the
  layout tab holding it, scrolls it into view in the Live Preview editor pane, highlights it
  briefly and focuses its first field.

## Presets (step 3)

### Content model (created by the Toolkit, idempotent)

- Settings (a `SettingsTable`, Toolkit → Blocks screen): presets on/off, the Matrix fields that offer
  them (default: `blocks` when it exists), the volume for screenshots (default: `media`).
- Section `toolkitBlockPresets` (channel, no frontend URIs), entry type `toolkitBlockPreset`: title,
  group (plain text, groups the modal), screenshot (Assets, one image, read-only for editors), and
  the chosen Matrix field(s) with their own handles. Created / updated from the Blocks screen.
- Managed with Craft's own UI and permissions: whoever can edit the section manages presets.
- The public / frontend GraphQL schema gets read access to the section (so the preset page can read
  it); presets are disabled for the frontend's lists simply because no project queries the section.

### Inserting a preset

- `Field::EVENT_DEFINE_INPUT_HTML` on the chosen Matrix fields adds an island next to Craft's
  "New block" button: **Add preset**, opening a modal (groups, search, screenshot cards, title).
- Choosing one reuses Craft's paste (**verified on Craft 5.12**, in the browser, top-level and a
  grid with nested columns and blocks, content included):
  1. save Craft's clipboard (`Craft.getLocalStorage('copiedElements')`);
  2. put the preset's nested entries there, in Craft's own format (from a Toolkit action, which
     also checks the user can view them):
     `{ type: 'craft\\elements\\Entry', id, draftId: null, revisionId: null, fieldId, ownerId: <preset id>, siteId, data: { entryTypeId } }`
     (`canPaste` rejects an item without `data.entryTypeId`, or whose type the field doesn't allow);
  3. `input.updatePasteBtn(items)`: `pasteEntries()` expects Craft's Paste button, created only
     when the clipboard has something (it fails on `$pasteBtn.addClass` otherwise), and
     `input.canPaste(items)` checks `maxEntries` and the entry types;
  4. `await input.pasteEntries(insertBefore | null)` (the field's `Craft.MatrixInput`:
     `jQuery('.matrix-field').data('matrix')`): Craft runs `elements/bulk-duplicate` (5.7+, with
     `checkAuthorization`) into the draft, then `matrix/render-blocks`, inserts, initializes and
     focuses the blocks;
  5. restore the clipboard and `input.updatePasteBtn(saved ?? [])` (hides the button again).

  The preset's blocks must be in **the same Matrix field** as the page (the preset entry type has
  that field), and whoever inserts a preset needs view access to the presets section.

- Fallback if paste can't be reused: a Toolkit action that duplicates the nested entries with
  `Elements::duplicateElement()` into the owner, then `matrix/render-blocks` and the same insertion.

### Screenshots: options for later

For now a preset's screenshot is an image uploaded by hand; the modal shows the title without one.
What was weighed for making them automatic (not decided):

- **Rendering HTML to an image without a browser** (Satori + resvg, Takumi, as in `nuxt-og-image`):
  only a CSS subset (flexbox, no grid, no stylesheets / UnoCSS classes), so real blocks don't come
  out as on the site. Fine for designed OG cards, not for this.
- **At Nuxt's build** (Playwright renders `/__preset/<id>`, an endpoint lists the images, the
  Toolkit reads it): exact, but a browser in the build stage, a build depending on Craft, and
  presets newer than the build without an image. Ruled out (no extra browser).
- **Live thumbnails**: the modal shows each preset as a scaled-down, non-interactive iframe of the
  frontend's `/__preset/<id>`, loaded when visible. Nothing generated or stored, always current;
  N frontend pages loaded when the modal opens (fine for tens of presets).
- **snapdom in the editor's browser** ([snapdom](https://github.com/zumerlab/snapdom),
  `@zumer/snapdom`): the steps below. Real images, cached in Craft; needs capture, upload and
  stale detection. Stale = missing, older than the preset's `dateUpdated`, or taken on another
  frontend build, which the Toolkit reads from Nuxt's own `/_nuxt/builds/latest.json` (`id` +
  `timestamp`, no layer code).

Both automatic options need the same frontend page `/__preset/<id>` (see the nuxt-layers plan).

Steps of the snapdom option, kept for when it's picked:

1. CP (Toolkit JS, any CP page, at most every few minutes): action `toolkit/block-presets/stale`.
   Server side it fetches `<frontend>/_nuxt/builds/latest.json` (frontend URL from Toolkit →
   Frontend, internal URL when known), and returns the presets whose screenshot is missing, older
   than the preset's `dateUpdated`, or taken on another build, each with its capture URL:
   `<frontend>/__preset/<id>?token=<preview token>&x-craft-preset-capture=1`.
2. For each one, in turn, the CP loads the URL in a hidden iframe (fixed 1440px wide, off screen).
   The frontend's preset page renders the preset's blocks with the project's own components, waits
   for fonts and images, captures its root with snapdom (WebP) and posts
   `{ source: 'craft-toolkit', type: 'preset:captured', id, image, width, height }` to the parent.
3. The CP checks `event.source` is its iframe and posts the image to
   `toolkit/block-presets/save-screenshot`, which replaces the preset's screenshot asset and stores
   the build key and the time. Errors are logged and retried next time; nothing blocks the editor.

### Split (PRs)

- **3a**: settings, section and entry type, Blocks screen, the Add preset button and modal,
  insertion. Screenshots uploaded by hand.
- **3b** (not decided): automatic screenshots, one of the options above.

## Status

- [x] **1. Groundwork.** Craft playground on the dev-starter content model
      (`playground/setup-blocks.php`), the Nuxt playground running on it (every page, both sites),
      block identity verified in GraphQL, protocol and API above.
- [x] **2. Clickable preview.** layer-craft: `CraftBlock`, `v-craft-block`,
      `live-preview-blocks.client.ts`, tests. Toolkit: `app/utils/blockPreview.ts`. Tried in the
      browser (playgrounds): top-level and nested blocks, a nested block inside a collapsed grid
      (expanded on the way), a block changed in the draft (DOM id 152, draft id 187: found through
      `canonicalId`), focus in CKEditor, scroll below the editor's sticky tabs.
- [x] **3a. Presets.** `BlockPresetsService` (settings, idempotent `setUp()` of the section, entry
      type and fields `toolkitPresetGroup` / `toolkitPresetScreenshot`, presets of a field as
      clipboard items), Toolkit → Blocks → Block Presets screen, `BlockPresetsController` (`presets` is an
      editor action), the `block-presets` island next to "New block" (`FieldHandlers`), the paste in
      `app/utils/blockPresets.ts`. Tried in the browser: modal (groups, search, screenshot or block
      types), a two-block preset and a grid with nested columns inserted at the end of the field,
      clipboard restored, scrolled to the new blocks. The playground's `setup-blocks.php` seeds three
      presets once the section exists. Found and fixed on the way: class-level events on the compat
      aliases never fired (`Compat::eventClass()`, AGENTS.md). Not done yet: inserting at a given
      position (Craft's "Add block above" menu), a preset page on the frontend.
- [x] **3a+. Cards mode and settings.** Presets on Matrix fields in cards mode too
      (`NestedInput` in `app/utils/blockPresets.ts` over `Craft.MatrixInput` / `Craft.NestedElementManager`,
      setting "Also on fields shown as cards"); several fields (`blocks`, `archiveBlocks`), each preset
      only in the fields it has blocks in. Live Preview click on cards: the outermost card around the
      block opens in its slideout, a nested block is found and focused there. Toolkit → Blocks → Block Preview
      (`BlockPreviewService`: on/off, focus, highlight, cards: slideout / none), read by the CP as
      `window.toolkitBlockPreview`; off → `preview:config` `selectable: false` and the frontend shows
      no outlines. Tried in the browser (the playground's `archiveBlocks` is in cards mode; the Nuxt
      playground doesn't render it, the card click was tried by posting the message from the CP).
- [x] **No iframe reload on the first change.** Craft's `Preview.updateIframe()` forced one when
      `elementEditor.settings.draftId` changed (the first change creates the provisional draft).
      `app/utils/livePreview.ts` now sends the draft's token (`preview:token`) to a page that
      announced protocol 2, aligns `preview.draftId`, and lets Craft post `entry:live-preview:updated`;
      older pages keep Craft's reload. Craft internals used: `updateIframe()`, `draftId`,
      `_activeTarget()`, `elementEditor.getTokenizedPreviewUrl()`: check them on each Craft update.
      All the CP's messages with the page go through `app/utils/previewChannel.ts`. Tried in the
      browser: same iframe after the first and second change, data from the draft, block click after it.
- [x] **Checks (2026-11-27).** `pnpm test` here, and in nuxt-layers lint, typecheck and tests of the
      whole workspace (run by the agent on the maintainer's request), green. Branches
      `feat/block-preview` pushed in both repos.
- [ ] **Next.** Insert a preset at a position (Craft's "Add block above" menu); the example config in
      `cms-starter` (presets section, a cards field); 3b and 3c below.
- [ ] **3b. Automatic screenshots.** Not decided: live thumbnails or snapdom (see "Screenshots:
      options for later"). Until then, uploaded by hand.
- [ ] **3c. "Save as preset"** from a block's action menu.
- [ ] **4. Editor → preview** (goal 3).

## Development environment

- **Craft:** the Toolkit playground (`ddev start` in `craft-toolkit`, then
  `https://craft-toolkit-playground.ddev.site/admin`, user `admin` / `changeme123`, local only). The
  plugin is symlinked, `pnpm dev` rebuilds the CP app on save.
- `playground/setup-blocks.php` (idempotent, needs `craftcms/ckeditor`, already in the playground's
  `composer.json`) builds the dev-starter content model the Nuxt playground queries:
  - sites `en` (primary) and `it` (`/it/`): the Nuxt playground sends its locale as the site handle;
  - `pageDefault` with `hero` (Content Block `heroPage`), `blocks` and `seo` (Toolkit SEO field);
  - `blocks` (inline) → `blockText`, `blockMedia`, `blockTextMedia`, `blockLauncher` →
    `launcherItems`, `blockGrid` → `columns` → `columnBlocks` → `columnBlockText`,
    `columnBlockMedia`; `links` → `linkItem`; CKEditor `body` / `text` as HTML strings;
  - the "Nuxt playground" preview target (`http://localhost:3000/`, `/it/` for Italian), the public
    GraphQL schema with every read scope;
  - the demo entries `homepage` and `blocks-demo` (every block type), **recreated on every run**.

  Run it with `ddev exec --dir /var/www/html/playground php setup-blocks.php`, then
  `php craft project-config/rebuild` so the YAML is written (the script runs outside a request).
  Images aren't seeded: media blocks are empty until assets are uploaded to the `media` volume.

- **Frontend:** the Nuxt playground in `nuxt-layers` (`playground/`), the reference site on the
  layers, built on the **dev-starter** content model. This Craft playground reproduces that model
  (decided: option a), so the Nuxt playground runs on it unchanged:

  ```bash
  # in nuxt-layers; the CA lets Node trust DDEV's certificate
  NODE_EXTRA_CA_CERTS="$(mkcert -CAROOT)/rootCA.pem" \
  NUXT_PUBLIC_BACKEND_URL=https://craft-toolkit-playground.ddev.site \
  NUXT_CACHE_ENABLED=false pnpm dev:playground
  ```

  `nuxt dev` downloads the local schema into `playground/schema.graphql`: **don't commit it**
  (`git checkout playground/schema.graphql` before committing).

## Coordination

- `nuxt-layers/plans/agent-skills.md` plans `/craft-add-block`, which generates a block's fragment
  and component. Once the layer has `CraftBlock` and `v-craft-block`, the generated blocks should
  spread the fragment and put the directive on their root, so every new block is clickable.

## Open questions

None right now.
