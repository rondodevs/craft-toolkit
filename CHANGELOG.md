# Changelog

## 1.14.0

- Cloudflare is purged after a deploy of the frontend, within about two minutes. It kept pages of the previous build, and opening one of them from a link reloaded the whole site. Only where Cloudflare purging is on, with nothing to set up. After a deploy the first visit to each page is slower, as after "Purge Cloudflare cache".

## 1.13.3

- Saving from Live Preview reloads the page again. On entries with an SEO field, opening the preview renamed the inputs of the SEO box in the page's sidebar: the browser asked to leave the page after a save, and by staying every following save failed ("No draft was identified by the request") and put the content back.

## 1.13.2

- Coming from Ether SEO, a social title equal to the automatic title is kept when the entry has a custom SEO title. It was dropped, and the custom title was shared in its place. Entries not saved since the migration get theirs back.

## 1.13.1

- Ether SEO's redirects are imported on deploy too. When `ether/seo` was already removed from Composer, as in the deploy after the migration, they stayed in Ether's table and stopped working.

## 1.13.0

- Sites that Craft renders itself, with Twig (`headlessMode` off), work with the Toolkit: the site root is no longer sent to the frontend URL, and a page not found follows the Toolkit's redirects, as `@studio-fes/nuxt-craft-toolkit` does for a Nuxt frontend. Headless sites work as before.

## 1.12.0

- Uploads (Toolkit → Assets → Uploads): images are optimized for the web when they are uploaded, at most 3840 px on the longest side and JPEG quality 92, with their color profile. **On by default, and the original file isn't kept**: a notice says so on Assets fields, in the Assets index and on an asset's page. It can be switched off, and "Optimize existing images" does the same to the images already uploaded, with the same names and URLs.
- Uploads have a size limit per type of file: 30 MB for images, 150 MB for videos, 50 MB for other files, on top of Craft's `maxUploadFileSize`. A site whose editors upload larger files (ZIPs, long videos) needs its limits raised after the update.

## 1.11.1

- The block presets dialog names the field when its label is hidden in the field layout: it said "Add a preset to __blank__".
- The redirect dialog lines up Site with Status: the Site select sat lower, pushed down by Craft's margin between fields.

## 1.11.0

- Redirects answer the frontend without reading the whole redirects table each time: the rules stay in Craft's data cache until a redirect is added, edited, deleted, reordered or imported, or an entry's URI changes. "Clear Caches → Data caches" clears it too.
- Redirects no longer count visits: the Hits and Last hit columns are gone from the list and from the CSV export, and their data is dropped from the database. Visits are better read from the CDN's or the frontend's analytics. `TOOLKIT_REDIRECT_HIT_TOKEN` can be removed from Craft and the sites; frontends on an older `@studio-fes/layer-craft` that still send hits get a 404, which they ignore.

## 1.10.1

- Redirects answer the frontend faster: with a recent `@studio-fes/layer-craft`, a chain of redirects is followed in Craft and sent in one answer, instead of one request from the frontend per redirect. Older frontends work as before.

## 1.10.0

- Unused Assets keeps the social images picked in SEO fields, on entries and as a field's default: they were listed as unused, since the field keeps them without a relation. Images that Ether SEO keeps in its old field values count as used too.
- Redirects with a relative destination send visitors to the frontend's host that was asked, keeping the site's path. Before, they went to the Craft site's base URL, Craft's own host in development.
- Live Preview: clicking another block closes the open card and drops its unsaved changes, as Craft's "Discard changes" does; clicking the open card again no longer opens it a second time. Archive blocks (cards mode) open their card.
- Adding a block preset no longer flashes Craft's Paste button; the Toolkit says which preset was added.

- The Toolkit speaks Italian, French and Spanish: every screen, dialog, field, check and message follows each user's CP language, with Craft's own terms.
- The Toolkit screens share one look: every on/off setting has its switch next to its label, notices and states (dev mode, the frontend connection, Streaming Video) are colored callouts that say their tone in words too, sections have real headings, and statuses show a colored dot. No more doubled rules between a collapsible section and the Save button. Redirects, Static Labels, Org Schema, SEO, the SEO field and the Streaming block follow it too. Screen readers get tabs tied to their panels, named search fields and switches, and status changes read out; dialogs put the cursor in their first field. Spacing follows one scale everywhere: the same gap between fields, sections and dialog parts on every screen.
- Toolkit settings use consistent action bars. Unused Assets keeps selection actions above the results, and Redirects moves deletion into the edit dialog.

- The entry redirect notice uses Craft’s sidebar warning panel. Toolkit badges, selectable tags and keyboard focus have distinct styling.
- Redirect actions stay visible in narrow layouts and Frontend switches use compact rows with accessible descriptions.

- The redirect tester shows the chain and flags cycles. Saving a literal source reports earlier rules that take priority.
- CSV import shows an itemized review before applying changes. Static Labels shows pending translations by site.

- Published entries show an outgoing redirect notice in the editor sidebar when their URL matches a rule for the current site. Users with redirect permissions can open the matching rule.

- Redirects, Static Labels, the Cache Explorer, SEO lists, the preset picker, and Unused Assets display long results in pages.

- Static Labels uses a compact list with a focused add and edit dialog. Toolkit dialogs keep keyboard focus inside and return it to the control that opened them.
- Editor screens use the full content area. Health groups checks into readable rows and keeps its refresh action above the results.

- Redirects reports errors in the URL tester and checks that the rule list is current before reordering.
- Static Labels checks for duplicate keys, renames shared keys across sites and asks before removing translations.
- Unused Assets scans across sites on demand and leaves results unselected for review. Changing volume clears the previous list.
- Average Color recalculates when an image file is replaced. Frontend shows which cache switches depend on the data cache.

- Org Schema saves only edited sites, including when a draft is copied from another site.

- The legacy Org Schema field is hidden from new field choices. The existing merge can be rerun to move remaining entry data into SEO structured data.

- Org Schema offers the published Organization, Person, and Place types from the bundled Schema.org vocabulary, with validated additional properties. Preview and GraphQL use the same node builder.

- Org Schema names identity types in plain language, supports all-day hours, and shows which location needs attention before saving incomplete hours. Existing ProfessionalService identities can still be edited.

- Redirects and Static Labels have compact list toolbars and first-use actions. The redirect tester opens in a modal.

- Static Labels has a responsive editor, clearer plural fields and a search reset. Toolkit navigation uses the same tab styling across sections.
- On Craft 5, administrators can purge all cache layers from Utilities → Caches. The old Toolkit link forwards to the utility. Org Schema uses shorter instructions for editors.

- Redirects pairs each source with its destination, labels the reorder buttons, and groups testing and rule help in collapsible sections. Old redirects no longer show a legacy source badge.

- Redirects, Static Labels and Org Schema have separate Craft sidebar entries and individually assignable permissions. Toolkit remains administrator-only. Automatic redirect settings are under Redirects and require administrator access. Existing CP links still work.
- Live Preview checks the iframe origin before accepting messages or sending draft tokens. Streaming video checks access to custom poster images on save.
- Redirect counters require a private `TOOLKIT_REDIRECT_HIT_TOKEN` on Craft and a compatible frontend. Unsigned cache clients require an explicitly configured `CACHE_API_TOKEN`. Redirect resolution continues without counters.
- Serialized settings writes prevent concurrent inserts from creating duplicate settings. Legacy JSON files are replaced atomically.

- Toolkit navigation switches views without reloading the control panel. Direct links and browser Back and Forward still work. Block Presets and Block Preview share the new Blocks section.
- Block presets (Toolkit → Blocks → Block Presets): ready-made blocks editors add to a Matrix field in one click. An “Add preset” button next to the field's “New block” opens a modal with the presets by group, a search, and each preset's screenshot (or its block types without one); choosing one adds its blocks, nested ones included, at the end of the field. The screen chooses the Matrix fields (the page builder, `blocks`, by default) and sets up the “Block presets” section, whose entries are the presets: title, group, screenshot and the same Matrix field as the pages, built with Craft's own editor. Inserting is Craft's own paste, so the blocks are duplicated into the draft as when copying them from another entry; the editor's clipboard is left as it was. Editors see the presets they can view. Works on Matrix fields in inline and cards mode (“Also on fields shown as cards”), and on several fields at once: each preset shows up only in the fields it has blocks in. Screenshots are uploaded by hand for now. Needs Craft 5.7+.
- Live Preview keeps the page on the entry's first change: Craft reloaded the frontend's iframe when the change created the draft; the Toolkit now sends the draft's token to the page (`@studio-fes/layer-craft` 3.2), which refetches its data in place. Frontends on an older layer keep Craft's reload.
- Fixed: on Craft 5, the handlers registered on the Craft 5 / 6 aliases never ran since the Craft 6 compatibility work (not in a release): the frontend wasn't purged when an asset was saved or deleted, average colors and streaming video weren't processed on save, and email links had no Subject and Body. Class-level events now go through `Compat::eventClass()`.
- Clickable blocks in Live Preview: clicking a block in the frontend's Live Preview opens it in the editor on the left, with the blocks around it expanded, its tab selected, scrolled into view, highlighted and its first field focused. Works for nested blocks (a grid's columns and the blocks in them) and for blocks a draft has already changed. The frontend marks its blocks with `v-craft-block` (`@studio-fes/layer-craft` 3.2). On a field in cards mode the card opens in its slideout, and a block nested in it is found and focused there. Toolkit → Blocks → Block Preview switches it off (the frontend then shows no outlines), and chooses whether the first field gets the focus, whether the block is highlighted, and what a click on a card does. Messages are only accepted from the Live Preview iframe.

## 1.9.1

- README: the frontend's server-side URL set by hand is `NUXT_CRAFT_INTERNAL_URL` (`@studio-fes/layer-craft` 2.1; `NUXT_CRAFT_TOOLKIT_BACKEND_URL` still works, deprecated).

## 1.9.0

- Toolkit → Frontend: the frontend's data cache, page cache (max age, paths it skips), CDN headers, redirects and `llms.txt` switched on and off from the CP, without touching the frontend's variables or restarting it. `@studio-fes/layer-craft` 2.1 reads them from `actions/toolkit/frontend-api/config` at startup and every minute, and right away after a save (signed `POST /__toolkit/config`). A cache switched back on is flushed first. Variables set on the frontend still win.
- Internal URL: Craft reports its address on the Docker network (`$CRAFT_INTERNAL_URL`, or `http://<container hostname>:$CRAFT_INTERNAL_PORT`, set by the craft-php image), and the frontend sends its server-side requests there once it answers with Craft's public key, without DNS, TLS and the proxy. It falls back to the public URL when the address can't be reached.

## 1.8.0

- Cache purge: the tags match the ones `@studio-fes/layer-craft` 1.3 builds from the GraphQL queries. A top-level entry also purges `archive:type:<type>` and `archive:*` (lists of its type, and lists of any section); an asset `archive:asset:<volume handle>` and `archive:asset:*`. Archive pages are purged when a new entry appears, also with an empty list or a query named differently.
- Cache purge: disabling an entry purges the pages that showed it. The purge job looked the entry up as live only, so a disabled, pending or expired entry purged nothing and stayed on the site.
- Cache purge: an entry with a future post date or expiry date is purged again when that date comes (a delayed queue job), since Craft saves nothing then. Moving an entry in a structure purges it and its lists.

## 1.7.0

- Signed cache API requests: Craft signs its requests to the frontend (purges, stats, the Health check) with an Ed25519 key derived from its security key, and the frontend (`@studio-fes/layer-craft` 1.2) checks them with Craft's public key, served at `actions/toolkit/cache-api/public-key`. Nothing to configure or share between the two services: no `CACHE_API_TOKEN`, no shared variable. A signature covers method, path, body and time, so a request can't be altered or replayed after 5 minutes. The token is still sent, for a frontend on an older layer.
- Health: the Authentication check says how the frontend let Craft in (signature, `CACHE_API_TOKEN`, or the old default token) and why it couldn't check signatures. A 403 from the frontend's URL is reported as an error in the way (a proxy or firewall), not as a refused token.
- nuxt-multi-cache 5 on the frontend (`@studio-fes/layer-craft` 1.2): purges by tag are applied during the request (`cacheTagInvalidationDelay: 0`), so Cloudflare is purged right after them instead of 10 seconds later. Craft reads the frontend's delay from `/__toolkit/health` (kept 10 minutes) and keeps waiting for a frontend that still delays its purges, or one it can't read. With the frontend's new page cache this order matters more: purged before the frontend, Cloudflare would refetch the stale HTML.
- Health: new checks on the frontend's nuxt-multi-cache. Its version; a `NUXT_MULTI_CACHE_API_AUTHORIZATION_TOKEN` that would make it refuse Craft's signed purges; whether purges by tag run during the request; the page cache (`NUXT_MULTI_CACHE_ROUTE`): off, on without purges on save, on the frontend's disk (one instance only) or on Redis; the tag registry on Redis.

## 1.6.0

- Health screen (Toolkit → Health): checks that Craft, the frontend and Cloudflare are set up to work together, and names the variable to set for each problem. Dev mode, admin changes and the GraphQL cache; failed jobs and a stuck queue worker; the frontend reachable, its backend being this Craft, the same cache API token on both sides; the frontend's data cache against purges on save; its CDN headers against Cloudflare purging, the Cloudflare credentials and the edge cache check. The frontend's settings come from `/__toolkit/health` (`@studio-fes/layer-craft` 1.1).
- KV cache: the auth token defaults to `$CACHE_API_TOKEN`, the variable the frontend reads too, so on Coolify one shared variable serves both services. Without it Craft still sends the old default `hunter` for now (Health warns). A token saved on the KV Cache screen still overrides it.

- Cache purge: saving an asset or an entry also purges the pages that show it inside Matrix blocks. In Craft 5 the relation belongs to the nested entry holding the field, so the purge walks up to its owners (block → column → page) and adds their `entry:{id}` tags.
- Cache purge: purges from saves and deletes are buffered and sent to the frontend together, 5 seconds after the first one, instead of one request per element. Saving a page saves each of its nested entries too, each with its own purge: they now become a single request. A failed request keeps its tags for the next one. Purges from the CP (settings screens, manual purges) are still sent right away.
- Cache purge: deleting an asset purges the pages that used it (tags collected before the delete).
- Cache purge: saving an SEO field's settings (title suffix, default image and robots, sources) or a site (its name in the title suffix) flushes the frontend cache: they reach every page without any element being saved.

## 1.5.0

- Email links no longer need "URL Suffix": without it, subject and body go in the link's value (`mailto:a@b.it?subject=…&body=…`, which Craft's Email type already accepts), so `url` is still the full mailto link. The address input and the chip show only the address, and the link's default label is the address too (in Twig and GraphQL alike). The whole value counts toward the field's Max Length (255 by default): the modal warns when the link goes over it. Fields with "URL Suffix" keep using the suffix, as in 1.4.0.
- Email links: Subject and Body are edited in a modal, opened by an "Add subject and body" button below the address (with the current subject shown next to it), with Reset, Cancel and Apply. Escape in a toolkit modal closes only the modal, not the slideout under it.
- CP forms can be built with formwerk (`@formwerk/core`, as in the frontends): FormTextField and FormTextAreaField are its text fields in Craft's field markup.

## 1.4.0

- Email links: Link fields with the Email type get Subject and Body inputs below the address. They're written into Craft's own URL suffix (`?subject=…&body=…`, encoded for mailto), so the link's `url` carries them, in Twig and GraphQL alike, with nothing to change in the frontend. Other params typed in the suffix (`cc`, `bcc`…) are kept; switching the link to another type takes subject and body out. Needs "URL Suffix" in the field's Advanced fields.

## 1.3.0

- CP: Average Color, Streaming Video and Unused Assets are tabs of one "Assets" item in the Toolkit nav; Root redirect is a tab of "Advanced", next to the cache purges ("Purge caches"). Each tab keeps its URL (`toolkit/average-color`, `toolkit/redirect`…); `toolkit/assets` and `toolkit/more` open the first one.
- Average Color covers videos too: a video gets its poster's color (the frame or image shown before it plays), when Streaming Video sets or changes the poster. Videos with a poster from before get theirs the next time they're encoded. Read from the poster's file, so a replaced poster frame gets its new color.

## 1.2.2

- Streaming Video: once a video's HLS streams are ready, the Streaming block has **Re-encode MP4** and **Re-encode HLS** instead of one Re-encode, to encode one of them again without the other. With HLS off, or streams failed or out of date, Re-encode still encodes everything.
- Fixed: releasing an encoding job from the queue (Queue Manager → Release) didn't stop it: the worker kept running ffmpeg to the end and the video stayed "Processing". ffmpeg is now stopped within a second, and the video shows "Failed" (Stopped from the queue), ready to be re-encoded.
- Security: the SEO rules posted with a field layout's settings slideout were read before Craft checked the request (login, CSRF, admin, `allowAdminChanges`), so requests from anyone reached that code, and cleared the GraphQL caches. They're now saved only for admins with admin changes allowed and a valid CSRF token.
- Security: the poster's image preview in the Streaming block checks that the editor can view that image's volume.

## 1.2.1

- Same code as 1.2.0, which Packagist published without the built CP app (Toolkit screens empty): update to 1.2.1. Releases are now tagged by the Release workflow itself (`gh workflow run release.yml -f version=…`), on the commit with the build.

## 1.2.0

- Streaming Video: every video gets a progressive MP4 (H.264/AAC, fast start), HLS on or off, in the highest selected quality up to 1080p, next to the streams; `mp4ProgressiveUrl` on assets in GraphQL returns it, null until it's encoded. With HLS on, the same job encodes the MP4 first, then the streams; switching HLS off deletes the streams and keeps the MP4. The poster is extracted at the start of the job instead of the end. The status reads "Ready" instead of "HLS Ready", and the Streaming block shows it with HLS off too.
- `EncodingProfile::VERSION` is 4: "Queue videos" queues every video, HLS or not, so they all get an MP4 (and re-encodes the streams of those with HLS on). On a large library that's a lot of encoding: run it when the worker is free.

## 1.1.0

- New "Redirects" screen: URL redirects for headless frontends, applied by `@studio-fes/nuxt-craft-toolkit` before rendering. Path, pattern (`blog/(.*)` → `news/$1`) or full-URL sources matched like Ether SEO's, in order; 301/302/307/308, per site or all; hits and last hit; search, reorder, CSV import/export, a URL tester. Stored in the database (`toolkit_redirects`, created on first use), like content. Changes clear the frontend's `redirects` cache tag through the KV Cache settings; "Frontend redirects" in Utilities → Caches does it by hand.
- Automatic redirects: when a live entry's URI changes, its old URI redirects to the new one and redirects to the old URI follow, so there are no chains. On by default (project config `toolkit.redirects.auto`).
- Ether SEO's redirects are imported into Redirects before it's uninstalled, from the migration and from the project config alike, instead of being dropped with its tables.
- `actions/toolkit/redirects-api/resolve` and `/hit` for the frontend; `actions/toolkit/seo-api/llms` lists the live pages with their AI summary for `/llms.txt`. The old "Redirect" screen (the site root to the frontend) is now "Root redirect".
- SEO field: the sections are tabs at the top (General, Social sharing, AI assistants, Structured data); the search and social previews open in a modal from any tab, and stay in sight in the entry's sidebar. Robots and the canonical URL live in the sidebar too, or in a "Search engines" tab where there's no sidebar.
- Structured data is checked as it's typed, against schema.org and Google's rich result rules for its type (`humanmade/schema-org-validator`): missing required properties, unknown ones, invalid values, Google's recommendations. Warnings only, never blocking a save. "Test the published page with Google" opens the Rich Results Test on live entries.
- Event structured data has place name and address fields, nested as a `Place` with a `PostalAddress`, as Google requires; an Event's old "Location" text becomes its place name.

## 1.0.0

- The CP is rewritten in Vue 3 + UnoCSS (`app/`, built by Vite): every Toolkit screen, the SEO and Org Schema field inputs, the Streaming block and the HLS preview. Same look, Craft's own classes; saves no longer reload the page. The CP needs the built app: release tags ship it, a checkout of `main` needs `pnpm install && pnpm build`.
- hls.js is bundled instead of loaded from jsDelivr.
- PHP: the settings tables share one `SettingsTable` helper (same tables and columns, existing settings are kept), actions answer JSON through `ApiController`, and each screen's data comes from `cp/screens/*Screen.php`. The `*Utility` classes, asset bundles and Twig screens are gone.
- Fixed: the Unused Assets screen failed with a PHP syntax error.

- New SEO field type: title, description, social title/description/image, robots, canonical URL, AI summary and "Exclude from AI" (`noai`, `noimageai`). Whatever the editor leaves empty comes from rules: ordered title/description/image sources, then a Twig template, with a prefix/suffix (e.g. the site name) on automatic titles only: a custom title replaces the whole title, as with Ether. One global field; each entry type can set its own rules from the field's settings slideout in its field layout (project config `toolkit.seo.layoutElements`). Exposed as `ToolkitSeo` in GraphQL, every value resolved.
- Ether SEO migration: a CP alert while Ether SEO is installed, and "Migrate and uninstall Ether SEO" in Toolkit → SEO (or `php craft toolkit/seo/migrate-ether`) switches its fields to the SEO type in place and uninstalls it. Stored values are read as they are; titles and descriptions come out the same.
- The SEO field has a "Structured data" section: the schema.org pieces the Org Schema field had (type-specific basic fields or JSON), returned as `seo { schema { type json } }`.
- The Org Schema field is deprecated. A migration (schema version 1.1.0) moves each entry type's pieces into its SEO field, drafts and revisions included, then removes the Org Schema field from the layouts (and its tab, when left empty) and deletes it. It runs before the project config is applied: the environment that updates writes the project config, the others only move their content. Entry types without an SEO field keep it, listed in Toolkit → SEO. **Breaking for frontends** that query `orgSchema` on entries: query `seo { schema { json } }`.
- Streaming Video: the frontend checklist, Help and Costs are in a modal ("Frontend, help and costs") instead of tabs; the section icon is a Font Awesome one like the others.
- The Ether SEO GraphQL queries keep working after the migration: `Ether_SeoData` becomes an interface of `ToolkitSeo`. Its `social`, `advanced` and `keywords` fields are deprecated and logged in Deprecation Warnings.

## 0.0.20

- Streaming Video: the Streaming field is replaced by a Streaming block that every video's edit form gets on its own, in every volume, with nothing in the layouts or the project config. HLS on/off and the picked frame are kept in the toolkit's table; videos already encoded stay on. Remove the `streamingVideo` field from the project config: its field type no longer exists.

## 0.0.19

- Streaming Video: with `CRAFT_STREAMING_VIDEO=true` and admin changes allowed, the Streaming field is added to the `media` volume's layout on its own, on video files only (once: removed afterwards, it stays removed). The Overview tab lists the volumes and adds the field to the others.

## 0.0.18

- New "Unused Assets" screen: finds the assets of a volume that no content uses (relations, reference tags, user photos, Org Schema logo, video posters, uploads younger than 24 hours all count as uses) and moves the ticked ones to the trash.
- New "Streaming Video" screen: HLS encoding of video assets in the queue, `hlsPlaylistUrl` on assets in GraphQL, conversion status in the asset sidebar. It replaces the separate craft-streaming-video plugin. Off unless `CRAFT_STREAMING_VIDEO=true`, the same variable that installs FFmpeg in the craft-php worker; the GraphQL field is always in the schema and is `null` while off.
- Streaming Video: Overview tab with videos by status, the latest failures and "Queue videos"; Settings tab with qualities; Costs tab on hosting, object storage and video services; Help tab for Nuxt with `@studio-fes/layer-craft`.
- Streaming Video field: HLS switched on per video (off by default), status, Re-encode, and a poster frame picker with a slider and 3 suggested moments found by scene detection.
- Streaming Video: the poster is an image asset, a frame of the video or an image uploaded or chosen in the field, returned as `videoPoster` in GraphQL (`videoPoster { ...Media }`) and shown as the video's CP thumbnail.
- Streaming Video: "Above 1080p" adds 1440p and 4K at their own bitrates, up to the source height.
- Streaming Video: the CP preview plays the HLS stream once the video is ready.
- DDEV playground: FFmpeg installed and Streaming Video switched on.

## 0.0.17

- Org Schema: opening hours are no longer dropped after saving. They are stored as schema.org strings (e.g. `Mo-Fr 09:00-18:00`), which the read path discarded, so the CP picker and the GraphQL `openingHours` field always came back empty.

## 0.0.16

- Cloudflare: tag purges are now batched. Every purge in a 60-second window goes out together as one request (or one per 100 tags), instead of one request per saved entry or asset, which hit Cloudflare's rate limit (HTTP 429) on bulk saves. A rate-limited purge is put back in the batch and retried.

## 0.0.15

- New "Advanced" screen, last in the Toolkit menu: "Purge all caches" clears Craft's caches (everything in Craft's Caches utility, GraphQL included), then flushes the KV cache, then purges the whole Cloudflare zone. Each layer can also be purged on its own. It replaces the KV Cache screen's emergency purge and the `toolkit/kv-cache/purge-everything` action.
- Cloudflare: the screen is split into tabs like KV Cache: Settings, Edge Cache (check and Cache Rules) and Purge.
- Cloudflare: the purge of the whole zone moved from the KV Cache screen to the Cloudflare screen, as "Purge Cloudflare cache".
- Cloudflare: new "Check edge cache" on the Cloudflare screen. It checks that the frontend sends `CDN-Cache-Control`, that the site is proxied, that pages come back `HIT` and previews never do, and, with a token that can read Cache Rules, that the zone's Cache Rule is set correctly.
- Cloudflare: "Create Cache Rule" creates the `HTML e payload` Cache Rule through the API, and "Fix Cache Rule" rewrites an existing wrong one in place: a rule for the host is never duplicated (needs the "Zone → Cache Rules → Edit" permission).
- Cloudflare: "View Cache Rules" shows the zone's Cache Rules in a modal, in the order they apply, marking the one the check uses and the rules after it that can override it.
- Cloudflare: "Create token on Cloudflare" now fills in "Cache Rules → Edit" too, next to "Cache Purge". When the saved token cannot read Cache Rules, the check and the modal link to the same form.
- The modal styles moved from the KV cache screen to the shared `toolkit.css` (`toolkit-modal-*` classes).

## 0.0.14

- Cloudflare now appears in the Toolkit menu in the CP sidebar. The sidebar is built from the same list as the Toolkit nav bar, so new screens show up in both.

## 0.0.13

- KV Cache: the manual flush is now an "Emergency purge" with three buttons, each asking for confirmation: "Flush KV only", "Purge Cloudflare only" and "Purge all" (KV first, then the whole Cloudflare zone). The Cloudflare purges run right away, even when Cloudflare purging is switched off, and show Cloudflare's error in the CP.
- Cloudflare: a skipped purge (switched off, or Zone ID / API token missing) is now logged.

## 0.0.12

- Cloudflare: new Toolkit screen to switch the Cloudflare purge on and off, with its own Zone ID and API token fields (`$ENV_VAR` supported, defaulting to `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_API_TOKEN`), a button that opens the Cloudflare token form pre-filled with the "Cache Purge" permission, and a button to verify them. Off by default in dev mode. Existing installs get the new settings columns automatically.
- KV Cache: the screen now opens on the Settings tab.

## 0.0.11

- KV Cache: purge the Cloudflare edge cache by tag (or everything on full flush) after each Nuxt cache purge, when `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_API_TOKEN` are set. Runs as a delayed queue job so it lands after nuxt-multi-cache's own tag purge.

## 0.0.10

- Settings > Plugins now shows a working "Settings" link for Toolkit that opens the plugin's own CP screen.
- Added a shared nav bar across all Toolkit CP screens (Site Config, KV Cache, Static Labels, Average Color, Redirect, Org Schema), each with an icon, so you can jump between sections without leaving the page.
- KV Cache: automatic on-save cache invalidation is now disabled by default when Craft is running in dev mode. It can still be turned on manually from the KV Cache settings screen; an explicitly saved value always takes precedence over the dev-mode default.

## 0.0.6

- Redirect Utility: allow anonymous access to the site redirect action, fixing a 403 Forbidden that guests hit on the homepage.

## 0.0.5

- KV Cache: detect when the Nuxt frontend cache endpoint is unreachable and temporarily skip purges (element save/delete handlers and the deferred purge job) until it comes back online, with a CP alert while this is active.
- Redirect Utility: require an authenticated (non-guest) user before resolving redirect settings, closing a guest-accessible path.

## 0.0.2

- Require PHP >= 8.4 to avoid platform conflicts with consuming projects.

## 0.0.1

- Initial release, extracted from the `modules/toolkit` module in `starter-craft`.
