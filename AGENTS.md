# AGENTS.md

Handoff note for developers and coding agents working on the Craft Toolkit.

## What This Is

An internal Craft CMS plugin (`rondodevs/craft-toolkit`, handle `toolkit`) for the studio fes headless
sites: Craft in the backend, Nuxt in the frontend on `@studio-fes/layer-craft` (repo `nuxt-layers`).
Many features have a frontend side in layer-craft, so a change here often comes with one there.
`README.md` describes every feature; `CHANGELOG.md` is what shipped.

**One codebase for Craft 5 and Craft 6.** On Craft 6 the plugin runs through `craftcms/yii2-adapter`.

Work that spans several PRs (or several repos) has a plan in `plans/<name>.md`, as in `nuxt-layers`:
read the one for your task before you start, keep its **Status** section up to date in the same
commit as the work, and remove the file when the last PR is merged.

- `plans/block-preview.md`: Matrix presets and a clickable Live Preview (with layer-craft, whose
  side is in `nuxt-layers/plans/block-preview.md`)

## How We Work

Same rules as `nuxt-layers` (its `AGENTS.md`, "How We Work"):

- **Maintainers run the checks, agents don't.** Agents never run `pnpm lint`, `pnpm typecheck`,
  `pnpm test`, `pnpm build` or `eslint` / `vue-tsc` themselves: they stop, give the exact command to
  run as `! <command>`, read the output, and go on only when it is green. Never claim a check
  passed without that output. (`pnpm dev`, the watcher, is fine.)
- **A new feature starts with a short spec** (what, where, public API, compatibility with existing
  sites, docs) and a verdict: GO (nothing to guess), ASK (a decision only the maintainer can take,
  with a recommendation), NO-GO (a blocker, or too big: propose a split).
- Agents don't publish, tag, merge PRs or push to `main`.
- Everything committed (code, docs, commits, changelog) is in English, even when the maintainers
  write to agents in Italian.

## Layout

| Path | |
| --- | --- |
| `src/Toolkit.php` | Plugin class: services (`setComponents`), CP and site URL rules, CP alerts, handler registration |
| `src/handlers/*Handlers.php` | Event handlers, one class per area, each with a static `register()` (or `init()`) called from `Toolkit::attachEventHandlers()` |
| `src/services/*Service.php` | The logic, as plugin components: `Toolkit::getInstance()->seo` |
| `src/controllers/` | CP actions (`toolkit/<controller>/<action>`) and the anonymous APIs the frontend calls |
| `src/cp/screens/*Screen.php` | One per Toolkit CP section: `props()` for its Vue screen. Sections are listed in `src/ToolkitSections.php` |
| `src/fields/` | Field types (SEO, Org Schema) and link types |
| `src/support/` | Shared helpers: `Compat` (Craft 5/6), `SettingsTable`, `RequestSigner`, `Normalize`, `Sites` |
| `src/compat/` | Class aliases that point to the Craft 5 or the Craft 6 class |
| `src/web/` | `ToolkitAsset` (the built CP app) and `Island` (where a Vue component mounts) |
| `app/` | The CP app: Vue 3 + TypeScript + UnoCSS, built by Vite into `src/web/dist` |
| `playground/` | A Craft install in DDEV with this plugin symlinked, for development |
| `plans/` | Plans of work in progress (see above) |

## Commands

```bash
ddev start                     # playground: https://craft-toolkit-playground.ddev.site/admin
pnpm install
pnpm dev                       # rebuilds the CP app on save (development mode, sourcemaps)
pnpm build                     # production build of the CP app
pnpm lint                      # ESLint on app/ (PHP is not linted)
pnpm typecheck                 # vue-tsc
pnpm test                      # lint + typecheck: what CI runs, with the build
# lint, typecheck, test and build are run by a maintainer (see How We Work)
ddev exec --dir /var/www/html/playground php craft <command>
```

The playground stores its files through Mutagen: something Craft writes in the container (project
config YAML, say) reaches the Mac after `ddev mutagen sync`.

## PHP

- **PHP 8.4, Craft 5 APIs.** `declare` nothing special; typed properties, constructor promotion,
  `readonly`, `match`, first-class callables are fine.
- **Craft 5 / Craft 6.** Never name a Craft 6 class (`CraftCms\Cms\…`) outside `src/support/Compat.php`.
  A difference between the two goes behind a `Compat` method (`Compat::isCraft6()`,
  `Compat::eachElement()`), a class that differs goes in `src/compat/` as an alias and in
  `Compat::ALIASES`. Code that touches Craft's CP JavaScript or markup stays in one module, so it
  can be switched for Craft 6 in one place.
- **Class-level events on a compat alias go through `Compat::eventClass()`:**
  `Event::on(Compat::eventClass(Asset::class), …)`. `Alias::class` is the alias's own name, which Yii
  compares with the sender's real class and parents, so `Event::on(Alias::class, …)` silently never
  fires. Type hints and `instanceof` on the alias are fine.
- **Where code goes.** Event wiring in a `handlers/` class, logic in a service, a CP screen as a
  `Screen` + an entry in `ToolkitSections::all()`. A new service is added to `setComponents()` in
  `Toolkit::init()` and to the class docblock (`@property-read`).
- **CP-only work is guarded** with `Craft::$app->getRequest()->getIsCpRequest()`; console requests
  skip web URL rules.
- **No install migrations for settings.** Settings tables are `SettingsTable`s, created on first
  use, so the plugin works as soon as Composer adds it. A real schema change gets a migration in
  `src/migrations/` and a `schemaVersion` bump.
- **Content structure the Toolkit needs** (a section, a field) is created by the Toolkit itself from
  a CP action or on first use, idempotently, never assumed to exist in a project.
- **Frontend-facing endpoints** are anonymous actions with `enableCsrfValidation = false`. On
  Craft 6 they also go in `Compat::registerCraft6Routes()` (Laravel's CSRF middleware). Requests
  from Craft to the frontend are signed with `RequestSigner`.
- **Strings shown to editors** go through `Craft::t()`.
- Static closures (`static function (…): void`) for event handlers, with typed event parameters.

## CP app (`app/`)

- **`app/main.ts` runs on every CP page**: keep it tiny. It mounts islands and starts small,
  dependency-free utilities (`initLivePreview()`). Anything with Vue or a library is imported lazily.
- **Islands.** PHP renders `Island::render('name', $props)` (a `<div data-tk-app>`); the name is
  registered in `app/islands.ts` with a lazy `import()`, so each island is its own chunk. Inputs an
  island adds must not make Craft's form look changed (`keepFormsClean`).
- **Components** in `app/components/{atoms,molecules,organisms,templates}`, auto-registered (no
  import lines). `vue`, `@vueuse/core`, `app/composables` and `app/utils` are auto-imported. `~` is
  `app/`.
- **Craft's globals** (`Craft`, `Garnish`, jQuery) are typed in `app/types/craft.d.ts`: add only what
  you use, and keep the code that reads Craft's DOM or calls Craft's JS in one place per feature.
- **Styling:** UnoCSS utilities next to Craft's own classes (`btn`, `field`…), which stay as they
  are. Look like the CP: Craft's spacing, colors and components first.

### Toolkit UI (the screens' design system)

Tokens and shared classes are in `app/styles/toolkit-ui.css`, built on Craft's own variables
(`--bg-success`, `--fg-warning`… on Craft 5, `--c-color-…` on Craft 6), so the screens follow the
CP and its dark mode. Use the pieces below instead of markup of your own:

| Need | Use |
| --- | --- |
| A part of a screen with a heading | `ScreenSection` (`title`, `description`, `#actions`): a labelled `<section>` with an `<h3>` under a Toolkit screen's `<h2>`, an `<h2>` on the sidebar pages (`ToolkitScreen` provides the level) |
| An on/off setting | `ToggleField`: the switch left of its label, instructions under it, `disabled-reason` when it depends on another one, `name` when Craft's form posts it (entry fields). Never a `Lightswitch` in a `Field` |
| A list of links (fields, entry types, locations) | `ul.toolkitList`; a wide table goes in `.toolkitTableRegion` |
| A text, select or other input | `Field` (Craft's field markup), side by side in `.toolkitSettingsGrid` |
| A notice about the screen or a section (dev mode, a state, a problem, a next step) | `Callout` (`tone`: neutral, info, success, warning, error; `title`; `#actions`; `live` when it changes after an action) |
| The state of an action or a check, in one line | `StatusLine` (`message`, `error`, `tone`: pass `status.tone` from `useAsyncAction`) |
| Views inside a screen | `TabGroup` with `panels="tk-…"` and one `TabPanel` per tab with the same prefix (or one `TabPanel :id="tab"` that follows the tab). A component shown more than once on a page puts `useId()` in the prefix |
| Optional settings or help kept out of the way | `<details class="toolkitDisclosure">` with its content in one `.toolkitDisclosureBody` |
| The buttons that end a form | `.buttons.toolkitActionBar` |

Spacing:

| Token | Value | Between |
| --- | --- | --- |
| `--tk-space-hair` | 0.125rem | optical alignment only |
| `--tk-space-1` | 0.25rem | parts of one control |
| `--tk-space-2` | 0.5rem | inline things: buttons, chips, a dot and its text |
| `--tk-space-3` | 0.75rem | a title and its content, rows of a list, a callout's padding |
| `--tk-space-4` | 1rem | fields side by side, a box's padding |
| `--tk-space-5` | 1.5rem | blocks of a screen, form or dialog (as Craft spaces its fields) |
| `--tk-space-6` | 2.25rem | sections |

- **Containers space their children, children never space themselves.** Forms, tab panels,
  section and disclosure bodies, dialog bodies and the screens' content are *stacks*: every
  visible child is `--tk-space-5` from the next (`--tk-space-6` around a section), whatever
  margins Craft's classes bring. A wrapper `div` around several blocks takes `.toolkitStack`; a
  form laid out as a row takes `.toolkitInline`. Two lists that read as one are one element (a
  single `<dl>`), or the gap between them differs from the gap inside them.
- **`pnpm lint` fails** (`scripts/check-spacing.mjs`) on a margin, padding or gap that isn't a
  token, a UnoCSS spacing off the scale (`0 0.5 1 2 3 4 6 9`), or `:uno:` anywhere but at the
  start of a `class` attribute (the utilities after it are not compiled). `pnpm lint:fix` moves
  values to the nearest step; a value that must stay ends its line with
  `spacing-exempt: <reason>`.
- **Before merging a layout change,** paste `scripts/spacing-audit.js` into the CP's console and
  run `await tkAuditAll()`: it opens every screen and its dialogs and measures the real
  distances. Every line must say `0 off`.
- **Buttons that open a dialog** have `aria-haspopup="dialog"`: screen readers announce it, and
  the audit only clicks those.

Rules:

- **No horizontal rules between parts of a screen** (no `<hr>`, no borders on sections, disclosures
  or action bars): space and headings separate them. Hairlines only divide rows of a list or table
  (`.toolkitCheckList`, Craft's `table.data`) and the tabs from their panel. Two rules never meet.
- **Tabs:** links that change the URL are `.toolkitTabs` (the Toolkit nav and a group's sections);
  views inside one screen are a `TabGroup` (segmented buttons). Not more than these two levels plus
  the nav.
- **Color is never the only signal:** a dot or callout also says its state in text (visible or
  `visually-hidden`), and every input has a label (`<label for>`, `aria-labelledby` or `label`).
- **Dialogs:** the first field gets `data-modal-focus`, so typing starts there; errors are a
  `Callout tone="error" live` above the buttons.
- **Copy:** labels say what the setting does when on ("Purge automatically on save"), instructions
  say what happens when off or what it depends on. Sentence case, `…` not `...` in placeholders.
- `src/web/dist` is not committed: CI builds it into each release tag.
- ESLint is `@studio-fes/eslint-config` (antfu): no semicolons, single quotes, 2 spaces.

## Translations

The CP is in Italian, French and Spanish as well as English, in the CP language of each user.

- **One source:** `src/translations/<language>/toolkit.json`, keyed by the English text. PHP reads it
  through `Craft::t('toolkit', …)` (`toolkit.php` loads the JSON), the CP app through `t()` /
  `tc()` / `<Translate>` (`app/utils/i18n.ts`, loaded before any island mounts).
- **Write whole sentences** with `{placeholders}`, never pieces joined together: `t('Purge {count}
  tags', { count })`, `Craft::t('toolkit', 'Unknown site: {handle}.', ['handle' => $handle])`. A
  sentence with markup in it is a `<Translate>` with slots, or a `v-html` of a `t()` whose
  translation keeps the tags (write `&amp;lt;` for a literal `<` in a template attribute).
- **Plurals:** `tc(count, 'one form', 'other form')` in the app, ICU in PHP
  (`{count, plural, one{# job} other{# jobs}}`).
- **Stays in English:** what the Toolkit creates in a project (field, section, tab names: they end
  up in project config), Cloudflare's own setting names, HTTP headers, SQL, command lines,
  GraphQL descriptions, logs. Mark such a line `i18n-exempt: <reason>`.
- **Terms** follow Craft's own translations (IT entry = articolo, ES asset = activo, FR/ES Matrix
  = Matrice/Matriz) so the Toolkit reads like the rest of the CP.
- **`pnpm lint` fails** (`scripts/check-translations.mjs`) on text not translated in a template,
  a script or PHP, and on a key missing from a language or unused. `node
  scripts/check-translations.mjs --write` adds new keys (empty) to every language and drops the
  unused ones; then translate them.

## Comments and docs

- Comments say **why** (the constraint, the Craft behavior being worked around), in one or two
  sentences, like the existing ones. No comments that repeat the code.
- A user-facing change gets a `CHANGELOG.md` line in the next version's section, written for the
  people who use the CP and run the sites, and a `README.md` update when a feature changes.
- A feature with a frontend side names the layer-craft version it needs.

## Git

- Conventional commits: `feat:`, `fix:`, `docs:`, `chore:`, short and in English
  (`feat: Toolkit → Frontend, the frontend's caches … managed from Craft`).
- Work on a branch, not on `main`. Releases are tagged by the `release` workflow from a
  `CHANGELOG.md` section.
