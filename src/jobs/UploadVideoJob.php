<?php

namespace rondodevs\toolkit\jobs;

use Craft;
use craft\helpers\UrlHelper;
use craft\queue\BaseJob;
use Exception;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\streamingvideo\ConversionStatus;
use rondodevs\toolkit\streamingvideo\ConversionStatuses;
use rondodevs\toolkit\Toolkit;
use Throwable;

/**
 * Hands a video to the streaming service: it fetches the file from its public URL and encodes
 * it, so this takes seconds and runs fine in Craft's web-triggered queue on shared hosting.
 * SyncVideoJob then follows it until it's ready.
 */
class UploadVideoJob extends BaseJob
{
    public int $assetId;

    public function execute($queue): void
    {
        $service = Toolkit::getInstance()->streamingVideo;
        $asset = Asset::find()->id($this->assetId)->one();
        $provider = $service->getProvider();

        // Deleted, or the setting changed since it was queued
        if (!$asset || !$provider || !$service->shouldEncode($asset)) {
            return;
        }

        try {
            $url = $asset->getUrl();

            if (!$url) {
                throw new Exception(Craft::t('toolkit', '{service} fetches the video from its URL, and this volume has no public URLs.', ['service' => $provider::label()]));
            }

            $previous = ConversionStatuses::get($this->assetId);
            ConversionStatuses::set($this->assetId, ConversionStatus::Processing);
            $remoteId = $provider->upload($asset, $this->absoluteUrl($url));
            ConversionStatuses::setRemote($this->assetId, $provider::handle(), $remoteId);

            // The copy of the replaced file, or the one on the service used before
            if ($previous && $previous['provider'] && $previous['remoteId'] && $previous['remoteId'] !== $remoteId) {
                $service->deleteRemote($previous['provider'], $previous['remoteId']);
            }

            $service->scheduleSync($asset);
        } catch (Throwable $e) {
            Craft::error("Upload to {$provider::label()} failed for asset {$this->assetId}: " . $e->getMessage(), __METHOD__);
            ConversionStatuses::set($this->assetId, ConversionStatus::Failed, error: $e->getMessage());

            throw $e;
        }
    }

    /**
     * A volume URL like `/uploads/video` is on Craft's own host, which on a headless site isn't
     * the site URL's: `@web` is, once a site sets it to the backend's URL.
     */
    private function absoluteUrl(string $url): string
    {
        $web = (string)Craft::getAlias('@web', false);

        if (str_starts_with($url, '/') && !str_starts_with($url, '//') && UrlHelper::isAbsoluteUrl($web)) {
            return UrlHelper::hostInfo($web) . $url;
        }

        return UrlHelper::siteUrl($url);
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('toolkit', 'Sending video to the streaming service');
    }
}
