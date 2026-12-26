<?php

namespace rondodevs\toolkit\streamingvideo\providers;

use rondodevs\toolkit\compat\Asset;
use Throwable;

/**
 * Cloudflare Stream: https://developers.cloudflare.com/stream/
 * The token needs Account → Stream → Edit.
 */
final class CloudflareStream extends StreamProvider
{
    private const API = 'https://api.cloudflare.com/client/v4/accounts/';

    public function __construct(
        private readonly string $accountId,
        private readonly string $apiToken,
        private readonly string $webhookSecret = '',
    ) {
    }

    public static function handle(): string
    {
        return 'cloudflare';
    }

    public static function label(): string
    {
        return 'Cloudflare Stream'; // i18n-exempt: product name
    }

    public function isConfigured(): bool
    {
        return $this->accountId !== '' && $this->apiToken !== '';
    }

    public function test(): void
    {
        $this->api('GET', '/stream/storage-usage');
    }

    public function upload(Asset $asset, string $url): string
    {
        $result = $this->api('POST', '/stream/copy', [
            'url' => $url,
            'meta' => ['name' => $asset->getFilename(), 'craftAssetUid' => $asset->uid],
        ]);

        return (string)$result['uid'];
    }

    public function fetch(string $remoteId): RemoteVideo
    {
        $video = $this->api('GET', '/stream/' . rawurlencode($remoteId));
        $state = $video['status']['state'] ?? '';

        if ($state === 'error') {
            return new RemoteVideo(RemoteVideo::FAILED, error: $video['status']['errorReasonText'] ?? $video['status']['errorReasonCode'] ?? null);
        }

        if (empty($video['readyToStream'])) {
            return new RemoteVideo(RemoteVideo::PROCESSING);
        }

        return new RemoteVideo(
            RemoteVideo::READY,
            hlsUrl: $video['playback']['hls'] ?? null,
            mp4Url: $this->mp4Url($remoteId),
            thumbnail: $video['thumbnail'] ?? null,
            duration: isset($video['duration']) && $video['duration'] > 0 ? (float)$video['duration'] : null,
        );
    }

    public function delete(string $remoteId): void
    {
        try {
            $this->api('DELETE', '/stream/' . rawurlencode($remoteId));
        } catch (Throwable $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        }
    }

    public function thumbnailUrl(string $thumbnail, float $time): string
    {
        return $thumbnail . '?' . http_build_query(['time' => sprintf('%.1Fs', $time), 'width' => 1920]);
    }

    public function webhookVideoId(string $body, array $headers): ?string
    {
        if (!self::verifySignature($headers['webhook-signature'] ?? null, $body, $this->webhookSecret, 'time', 'sig1')) {
            return null;
        }

        $uid = json_decode($body, true)['uid'] ?? null;

        return is_string($uid) && $uid !== '' ? $uid : null;
    }

    /**
     * Points the account's webhook at this site. Cloudflare keeps one per account: another site
     * on the same account stops getting its notifications.
     *
     * @return string The secret the notifications are signed with
     */
    public function registerWebhook(string $url): string
    {
        return (string)($this->api('PUT', '/stream/webhook', ['notificationUrl' => $url])['secret'] ?? '');
    }

    /**
     * The default MP4 download once it's encoded: asked for the first time the video is ready,
     * null until Cloudflare has made it.
     */
    private function mp4Url(string $remoteId): ?string
    {
        $path = '/stream/' . rawurlencode($remoteId) . '/downloads';
        $download = $this->api('GET', $path)['default'] ?? $this->api('POST', $path)['default'] ?? null;

        return ($download['status'] ?? null) === 'ready' ? ($download['url'] ?? null) : null;
    }

    private function api(string $method, string $path, ?array $body = null): array
    {
        $payload = $this->request($method, self::API . rawurlencode($this->accountId) . $path, [
            'headers' => ['Authorization' => 'Bearer ' . $this->apiToken],
        ], $body);

        return is_array($payload['result'] ?? null) ? $payload['result'] : [];
    }

    protected static function errorMessage(array $payload): ?string
    {
        $messages = array_filter(array_column($payload['errors'] ?? [], 'message'));

        return $messages ? 'Cloudflare: ' . implode(' ', $messages) : null; // i18n-exempt: the service's own message
    }
}
