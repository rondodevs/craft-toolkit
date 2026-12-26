<?php

namespace rondodevs\toolkit\jobs;

use Craft;
use craft\queue\BaseJob;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\streamingvideo\providers\RemoteVideo;
use rondodevs\toolkit\Toolkit;

/**
 * Asks the streaming service whether the video is encoded, and checks again later until it is:
 * the webhook does the same at once, but it's optional and may not reach a site.
 */
class SyncVideoJob extends BaseJob
{
    // About a day of checks, further and further apart
    private const MAX_ATTEMPTS = 60;

    // The MP4 comes after the stream: checked a few more times, then left to the next sync
    private const MP4_ATTEMPTS = 10;

    public int $assetId;

    public int $attempt = 0;

    /**
     * Seconds before check number $attempt: 30s, doubling up to half an hour.
     */
    public static function delay(int $attempt): int
    {
        return min(30 * 2 ** $attempt, 1800);
    }

    public function execute($queue): void
    {
        $service = Toolkit::getInstance()->streamingVideo;
        $asset = Asset::find()->id($this->assetId)->one();
        $video = $asset ? $service->syncRemote($asset) : null;

        if ($video === null || $this->attempt + 1 >= self::MAX_ATTEMPTS) {
            return;
        }

        $waiting = $video->state === RemoteVideo::PROCESSING
            || ($video->state === RemoteVideo::READY && $video->mp4Url === null && $this->attempt < self::MP4_ATTEMPTS);

        if ($waiting) {
            $service->scheduleSync($asset, $this->attempt + 1);
        }
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('toolkit', 'Checking video on the streaming service');
    }
}
