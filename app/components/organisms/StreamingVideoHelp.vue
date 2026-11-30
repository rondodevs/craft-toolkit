<script setup lang="ts">
interface StreamingVideoHelpProps {
  envVar: string
}

const props = defineProps<StreamingVideoHelpProps>()

const fragment = `fragment VideoPoster on media_Asset {
  id
  url
  width
  height
  alt
}

fragment MediaInterface on media_Asset {
  id
  url
  alt
  title
  width
  height
  format
  kind
  hlsPlaylistUrl           # null until encoded, or with HLS off
  mp4ProgressiveUrl        # progressive MP4, up to 1080p, HLS on or off: null until encoded
  videoPoster {            # the poster, an image asset
    ...VideoPoster
  }
  __typename
}`

const usage = `<CraftMedia :media="block.media" />`

const options = `<CraftMedia
  :media="block.media"
  :video-props="{
    controls: true,
    autoplay: false,
    hlsConfig: { maxBufferLength: 10 },  // more hls.js options
  }"
/>`

const symptoms = computed(() => [
  [t('The site plays the original file'), t('<code>hlsPlaylistUrl</code> is null: HLS switched off on the video, not encoded yet (Overview tab), <code>{variable}</code> off, or the volume has no Base URL. <code>mp4ProgressiveUrl</code> is null for the same reasons, HLS switch aside.', { variable: props.envVar })],
  [t('CORS errors on <code>.m3u8</code>/<code>.ts</code>'), t('The files are on another domain than the frontend: allow <code>GET</code> from its origin (craft-php already does it, a bucket or CDN must too).')],
  [t('<code>videoPoster</code> is null'), t('The frame isn’t extracted yet (queue), <code>{variable}</code> is off, or the schema can’t see the volume.', { variable: props.envVar })],
  [t('The site shows an old poster or no stream'), t('Craft clears its GraphQL cache for the asset on its own; on Nuxt, clear <code>nuxt-multi-cache</code> or wait for the CDN.')],
  [t('Encoding fails'), t('The error is on the Overview tab. “FFmpeg/FFprobe not found”: the worker lacks FFmpeg. Containers other than MP4/MOV, MKV/WebM and MPEG-TS are refused: convert to MP4.')],
])
</script>

<template>
  <Prose>
    <p v-html="t('How to stream a video on a Nuxt site built on <code>@studio-fes/layer-craft</code>: the Craft fields, the GraphQL fragment, and <code>&amp;lt;CraftMedia&amp;gt;</code>, which plays HLS on its own.')" />

    <h3>{{ t('1. In Craft, once per project') }}</h3>
    <ol>
      <li v-html="t('Set <code>{variable}=true</code> on the app and redeploy (on craft-php it also installs FFmpeg in the worker).', { variable: envVar })" />
      <li v-html="t('Nothing else: every video’s edit form, in every volume, gets the <strong>Streaming</strong> block on its own.')" />
      <li v-html="t('In the GraphQL schema, allow the video volume: the posters live in it too, in <code>video-posters/</code>.')" />
    </ol>

    <h3>{{ t('2. On each video') }}</h3>
    <ul class="bullets">
      <li>{{ t('Every video gets a progressive MP4 (up to 1080p) in the queue after saving, HLS on or off.') }}</li>
      <li v-html="t('<strong>Convert to HLS</strong> is off by default: switch it on and save, and the streams are encoded too. Switching it off deletes the streams and keeps the MP4.')" />
      <li v-html="t('The <strong>poster</strong>, in the same block, is a frame of the video, HLS on or off: at first the strongest scene change. To change it, drag the slider or pick one of the 3 suggested moments and save, or use <strong>Upload image</strong> / <strong>Choose from assets</strong>. A custom image stays until a frame is picked again.')" />
      <li v-html="t('The poster is also the video’s thumbnail in the CP. Once its streams are ready, <strong>Preview</strong> plays the stream.')" />
      <li v-html="t('<strong>Re-encode</strong> queues the video again even when it’s up to date.')" />
    </ul>

    <h3>{{ t('3. The GraphQL fragment') }}</h3>
    <p v-html="t('In the Nuxt app, add the two fields to the media fragment (e.g. <code>queries/interfaces/media.gql</code>). <code>media_Asset</code> comes from the volume handle.')" />
    <pre><code>{{ fragment }}</code></pre>
    <p class="light" v-html="t('Inside <code>MediaInterface</code> the poster can’t use <code>...Media</code>: GraphQL forbids a fragment that includes itself. Where you need the poster as a full asset, e.g. to show it with <code>&amp;lt;CraftImage&amp;gt;</code>, query <code>videoPoster { ...Media }</code> next to <code>...Media</code>.')" />

    <h3>{{ t('4. In Nuxt') }}</h3>
    <p v-html="t('Update <code>@studio-fes/layer-craft</code> to the release with HLS support (0.7.0). <code>&amp;lt;CraftMedia&amp;gt;</code> needs no changes:')" />
    <pre><code>{{ usage }}</code></pre>
    <ul class="bullets">
      <li v-html="t('With <code>hlsPlaylistUrl</code> it plays HLS (<code>hls-video-element</code>), otherwise the original file. While a video is being encoded, the site keeps working.')" />
      <li v-html="t('<code>videoPoster.url</code> becomes the <code>poster</code> of the <code>&amp;lt;video&amp;gt;</code>.')" />
      <li v-html="t('The quality is capped to the player size (<code>capLevelToPlayerSize</code>): a small player never loads 1080p or 4K. That’s most of the savings in the Costs section.')" />
    </ul>
    <p v-html="t('Options, through <code>video-props</code>:')" />
    <pre><code>{{ options }}</code></pre>
    <p class="light" v-html="t('<code>useHls: false</code> forces the original file; <code>poster: …</code> overrides the one from Craft.')" />

    <h3>{{ t('If something doesn’t work') }}</h3>
    <DocTable :head="[t('Symptom'), t('Check')]" :rows="symptoms" />
  </Prose>
</template>
