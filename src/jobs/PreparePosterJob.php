<?php

namespace rondodevs\toolkit\jobs;

use Craft;
use craft\queue\BaseJob;
use Exception;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\streamingvideo\FFmpeg;
use rondodevs\toolkit\Toolkit;

/**
 * Extracts the poster frame, without re-encoding the video.
 * In the queue because FFmpeg is only installed in the worker.
 */
class PreparePosterJob extends BaseJob
{
    public int $assetId;

    public function execute($queue): void
    {
        $service = Toolkit::getInstance()->streamingVideo;
        $asset = Asset::find()->id($this->assetId)->one();

        // HLS on or off: every video gets a frame, for its thumbnail at least
        if (!$asset || !$service->needsPoster($asset)) {
            return;
        }

        // A streaming service's poster is its frame, downloaded: no FFmpeg
        if (!$service->usesProvider() && !FFmpeg::isAvailable()) {
            throw new Exception(Craft::t('toolkit', 'FFmpeg/FFprobe not found where the queue worker runs: on craft-php, set {variable}=true and redeploy', ['variable' => $service::ENV_VAR]));
        }

        $service->ensurePoster($asset);
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('toolkit', 'Extracting video poster frame');
    }
}
