# Plan: Streaming Video through Cloudflare Stream or Mux

Agents (and people) picking this up: read this file first, then `AGENTS.md`, and update the
**Status** section in the same commit as the work. Remove the file when the last PR is merged.

## Why

Streaming Video encodes with FFmpeg in the queue worker of the craft-php image. Shared hosting
(Infomaniak and the like) has no FFmpeg, often no `exec`, and no long-running worker: there the
Toolkit can't encode at all, and sites are moving there. A video service does the encoding and the
delivery instead, and Craft only talks to its API.

## Goals

1. **Encoding setting** in Toolkit → Streaming Video → Settings: _This server (FFmpeg)_, as today
   and the default, _Cloudflare Stream_ or _Mux_, with their credentials (plain or `$ENV_VAR`, like
   the Cloudflare cache settings) and a **Test connection** button.
2. **Detection.** When this server can't encode (no `exec`, no FFmpeg) and no service is chosen,
   the Overview says so and points to the services.
3. **Same public API.** `hlsPlaylistUrl`, `mp4ProgressiveUrl` and `videoPoster` (GraphQL) and the
   service's `getPlaylistUrl()`, `getMp4ProgressiveUrl()`, `getPoster()` (Twig) return the
   service's URLs: frontends don't change. The CP preview plays the service's stream.
4. **No long jobs.** Saving a video queues a job that asks the service to fetch the file from its
   public URL (seconds); the service encodes. A delayed job checks the status until the video is
   ready (works with Craft's web-triggered queue); a signed webhook makes it instant.
5. **Poster** from the service's thumbnail at the chosen time, saved as the poster asset as today;
   suggested moments at a quarter, half and three quarters of the duration.
6. **Delete** the service's copy with the asset; switching service re-uploads on the next
   "Queue videos".

## Decisions

- **Cloudflare Stream first, Mux implemented too** (maintainer, 2026-12-19).
- **Upload by URL** (Cloudflare `stream/copy`, Mux `inputs[].url`): the file never goes through
  PHP. The volume needs public URLs; a site behind a password can't use it yet. Direct uploads
  from the editor's browser are a possible later step.
- **Credentials in the Toolkit's settings table**, plain or `$ENV_VAR`, per environment like the
  other Toolkit settings. Defaults: `$CLOUDFLARE_ACCOUNT_ID`, `$CLOUDFLARE_STREAM_API_TOKEN`,
  `$MUX_TOKEN_ID`, `$MUX_TOKEN_SECRET`, `$MUX_WEBHOOK_SECRET`.
- **Every video goes to the service** (the per-video "Convert to HLS" switch is for FFmpeg only):
  a service always streams HLS, and it's what the frontend plays.
- **MP4**: Cloudflare's default download (requested once the video is ready), Mux's `highest`
  static rendition.
- **Webhooks are optional.** Cloudflare has one webhook per account: registering it replaces any
  other site's, so it's a button with that warning. Mux webhooks are set in its dashboard; the
  screen shows the URL to paste and takes the signing secret.
- Signed/private playback and analytics are out of scope.

## Status

- [x] Plan
- [ ] PR 1: providers (Cloudflare Stream, Mux), settings, detection, jobs, webhook, CP, docs:
      written on `feat/streaming-providers`. Tried on a real Cloudflare account (2026-12-26): test
      connection, upload by URL, HLS, MP4, poster, replace and delete. Still to try: the screen in
      the CP, the webhook, Mux
