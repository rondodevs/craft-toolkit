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
const ready = { source: 'craft-toolkit', type: 'preview:ready', version: 1 }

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

CP → preview (goal 3, not built yet):

```ts
const highlight = { source: 'craft-toolkit', type: 'block:highlight', id: '8' }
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
- Presets (step 3): a hidden section managed by the Toolkit, a Matrix field setting for which fields
  show the button, an action that duplicates a preset's nested entries into the draft being edited
  at a given position, and a Vue island for the modal.

## Status

- [x] **1. Groundwork.** Craft playground on the dev-starter content model
      (`playground/setup-blocks.php`), the Nuxt playground running on it (every page, both sites),
      block identity verified in GraphQL, protocol and API above.
- [x] **2. Clickable preview.** layer-craft: `CraftBlock`, `v-craft-block`,
      `live-preview-blocks.client.ts`, tests. Toolkit: `app/utils/blockPreview.ts`. Tried in the
      browser (playgrounds): top-level and nested blocks, a nested block inside a collapsed grid
      (expanded on the way), a block changed in the draft (DOM id 152, draft id 187: found through
      `canonicalId`), focus in CKEditor, scroll below the editor's sticky tabs. Waiting for the
      maintainers' checks (`pnpm test` here, `pnpm --filter @studio-fes/layer-craft test|typecheck|lint`).
- [ ] **3. Presets.** Hidden section and field setting, insert action, modal with screenshots;
      then "Save as preset" from a block's action menu.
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
