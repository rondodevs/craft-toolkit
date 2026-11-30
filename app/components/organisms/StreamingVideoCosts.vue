<template>
  <Prose>
    <p>{{ t('What streaming video costs, when it’s worth buying object storage (S3), and when a video service like Mux is the better choice. Written for portfolios and small e-commerce sites on Hetzner servers managed with Coolify.') }}</p>

    <p v-html="t('<strong>In short</strong>: keep the videos on the server’s local volume, which costs nothing extra. Buy object storage only when the server runs short of disk or bandwidth, or when web and worker run on different servers. Use Mux for the clients whose product is video.')" />

    <h3>{{ t('Prices') }}</h3>
    <p class="light">
      {{ t('As of October 2026, from public pricing pages that don’t fully agree with each other. Check them before quoting a client.') }}
    </p>
    <DocTable
      :head="[t('Service'), t('Included'), t('Beyond that')]"
      :rows="[
        [t('Hetzner Cloud server (EU)'), t('20 TB of traffic per month, per server'), '~€1/TB'],
        [t('Hetzner Object Storage'), t('~€5-6.5/month for 1 TB stored + 1 TB of traffic'), t('~€1/TB of traffic. Traffic inside the same region and API calls are free')],
        [t('Mux'), t('Free plan: 100,000 minutes watched per month, <strong>max 10 videos</strong>'), t('Launch plan $20/month with usage credit; at 1080p ~$0.0012 per minute watched and ~$0.00375 per minute stored per month')],
      ]"
    />

    <h3>{{ t('Assumptions') }}</h3>
    <ul class="bullets">
      <li v-html="t('<strong>30 MB per minute watched</strong> (~4 Mbit/s): a mix of 1080p on desktop and 480p/720p on mobile. This holds <strong>only if the frontend sets <code>capLevelToPlayerSize</code></strong>; without it most viewers get 1080p, count ~40 MB per minute.')" />
      <li v-html="t('So <strong>1 TB ≈ 33,000 minutes watched</strong> (550 hours).')" />
      <li v-html="t('<strong>155 MB stored per minute of video</strong>: the default HLS qualities up to 1080p (~80 MB) plus the original upload (~75 MB). So <strong>1 hour of video ≈ 9 GB</strong>. Adding 1440p and 4K takes ~190 MB more per minute, plus a larger original: count <strong>~25 GB per hour</strong>.')" />
      <li>{{ t('Encoding costs nothing extra in every option: it runs on your worker, and Mux’s basic encoding is free.') }}</li>
    </ul>

    <h3>{{ t('Monthly cost by project size') }}</h3>
    <DocTable
      :head="[t('Project'), t('Video library'), t('Minutes watched / month'), t('Traffic'), t('Toolkit, local volume'), t('Mux')]"
      :rows="[
        [t('Small portfolio'), t('10 min (~1.6 GB)'), '5,000', '0.15 TB', t('€0 extra'), t('$0 if ≤10 videos, else $20')],
        [t('Portfolio with showreel'), t('30 min (~4.7 GB)'), '50,000', '1.5 TB', t('€0 extra'), t('$0 if ≤10 videos, else $20')],
        [t('Small e-commerce'), t('120 min (~19 GB)'), '200,000', '6 TB', t('€0 extra, but 30% of the server’s traffic'), '~$120'],
        [t('Busy e-commerce / campaign'), t('500 min (~78 GB)'), '1,000,000', '30 TB', t('~€10 overage, and too many concurrent viewers for one server: needs object storage (~€35 total)'), '~$1,080'],
      ]"
    />
    <p v-html="t('With a local volume the videos cost nothing beyond the server you already pay, as long as it has disk and traffic left. <strong>All projects on the server share the same disk and the same 20 TB.</strong> The difference is all in delivery: 1,000 minutes watched cost about <strong>€0.03</strong> of Hetzner traffic against about <strong>$1.20</strong> on Mux, once its free minutes are used up.')" />

    <h3>{{ t('Concurrent viewers') }}</h3>
    <p v-html="t('Playback is only static files served by nginx without PHP: 100 people watching the same video cost almost nothing in CPU. The limit is <strong>bandwidth</strong>, each viewer downloads continuously at the quality they’re watching.')" />
    <DocTable
      :head="[t('Quality'), t('Peak per viewer'), t('100 viewers')]"
      :rows="[
        ['2160p (4K)', t('~17.3 Mbit/s'), t('~1.7 Gbit/s')],
        ['1440p', t('~9.8 Mbit/s'), t('~980 Mbit/s')],
        ['1080p', t('~5.5 Mbit/s'), t('~550 Mbit/s')],
        ['720p', t('~3.3 Mbit/s'), t('~330 Mbit/s')],
        ['480p', t('~1.7 Mbit/s'), t('~170 Mbit/s')],
      ]"
    />
    <p v-html="t('On a 1 Gbit/s link that’s roughly <strong>100-200 concurrent viewers</strong> up to 1080p, and <strong>about 50 at 4K</strong>: with <code>capLevelToPlayerSize</code> only viewers on large, high-density screens get it. Past that nothing crashes, players switch to lower qualities, but every site on the server slows down.')" />

    <h3>{{ t('When to buy object storage') }}</h3>
    <p v-html="t('Most portfolios and small e-commerce sites never need it. It starts to make sense when the <strong>server</strong> (all its projects added up, not one site) runs into one of these limits:')" />
    <DocTable
      :head="[t('Signal (whole server)'), t('Local volume is fine'), t('Start thinking about it'), t('Buy object storage')]"
      :rows="[
        [t('Video stored (HLS + originals)'), t('Under ~20 GB (~2 hours of video)'), t('20-50 GB, or video over ~30% of the disk'), t('Over ~50 GB (~5-6 hours), or disk over ~70% full')],
        [t('Peak concurrent viewers'), t('Under ~50'), '~50-100', t('Over ~100: the 1 Gbit/s link is the limit')],
        [t('Video traffic per month'), t('Under ~5 TB'), '~5-15 TB', t('Over ~15 TB, close to the 20 TB included')],
        [t('Backups and server moves'), t('Backed up and restored in minutes'), t('Backups get slow or heavy because of the videos'), t('Restoring or moving takes hours because of the videos')],
        [t('Architecture'), t('Web and worker on the same server'), '', t('Web and worker on different servers, or more than one web container')],
      ]"
    />
    <ul class="bullets">
      <li v-html="t('<strong>The cost is per account, not per client</strong>: ~€5-6.5/month covers 1 TB stored and 1 TB of traffic for every project in it.')" />
      <li v-html="t('<strong>If only the disk is short</strong> and traffic is low, a bigger server or a Hetzner Volume is simpler: no CORS, no new filesystem.')" />
      <li v-html="t('<strong>Put the bucket in the same location as the server</strong>: the worker downloads every original to encode it, and traffic within the region isn’t billed.')" />
      <li v-html="t('<strong>Only the video volume needs to move</strong>: images can stay on the local volume.')" />
    </ul>

    <h3>{{ t('When to use a video service instead') }}</h3>
    <p>{{ t('On money alone the Toolkit always wins. A service like Mux is worth it for other reasons:') }}</p>
    <DocTable
      :head="[t('Signal'), t('Why the Toolkit falls short')]"
      :rows="[
        [t('Hours of new video every week, or videos online minutes after upload'), t('Encoding runs on the same worker as every other queue job, at roughly real time or slower for each quality')],
        [t('Automatic captions, viewer analytics, private/signed videos, DRM, live streaming'), t('Not supported')],
        [t('Maintaining it for a client costs more than their Mux bill'), t('Support, FFmpeg and Craft updates are on you')],
        [t('The client wants a provider with an SLA'), t('No SLA: you are the provider')],
      ]"
    />
    <p>{{ t('Mux is a US service that collects viewer analytics by default: one more processor to declare in the client’s privacy policy.') }}</p>
    <p v-html="t('<strong>Rule of thumb</strong>: local volume by default, object storage when the server runs short of disk or bandwidth, Mux for the clients whose product is video (courses, video-heavy campaigns, streaming).')" />

    <h3>{{ t('Moving the videos to Hetzner Object Storage') }}</h3>
    <ol>
      <li>{{ t('Create a public-read bucket and an access key in Hetzner Cloud, in the same location as the server.') }}</li>
      <li v-html="t('Create a filesystem with an S3-compatible plugin that supports a custom endpoint (e.g. <code>https://fsn1.your-objectstorage.com</code>), with an absolute Base URL.')" />
      <li v-html="t('Allow <code>GET</code> from the frontend’s origin in the bucket’s CORS settings.')" />
      <li v-html="t('Point the video volume to the new filesystem, move the existing files, then <strong>Queue videos</strong> to encode into the bucket.')" />
    </ol>
  </Prose>
</template>
