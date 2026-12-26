<?php

namespace rondodevs\toolkit\streamingvideo\providers;

use rondodevs\toolkit\compat\Asset;
use Throwable;

/**
 * Mux Video: https://www.mux.com/docs
 * An access token with Mux Video read and write.
 */
final class Mux extends StreamProvider
{
    private const API = 'https://api.mux.com/video/v1/assets';

    public function __construct(
        private readonly string $tokenId,
        private readonly string $tokenSecret,
        private readonly string $webhookSecret = '',
    ) {
    }

    public static function handle(): string
    {
        return 'mux';
    }

    public static function label(): string
    {
        return 'Mux'; // i18n-exempt: product name
    }

    public function isConfigured(): bool
    {
        return $this->tokenId !== '' && $this->tokenSecret !== '';
    }

    public function test(): void
    {
        $this->api('GET', '?limit=1');
    }

    public function upload(Asset $asset, string $url): string
    {
        $data = $this->api('POST', '', [
            'inputs' => [['url' => $url]],
            'playback_policies' => ['public'],
            // The MP4 that mp4ProgressiveUrl returns
            'static_renditions' => [['resolution' => 'highest']],
            'passthrough' => $asset->uid,
        ]);

        return (string)$data['id'];
    }

    public function fetch(string $remoteId): RemoteVideo
    {
        $asset = $this->api('GET', '/' . rawurlencode($remoteId));
        $status = $asset['status'] ?? '';

        if ($status === 'errored') {
            return new RemoteVideo(RemoteVideo::FAILED, error: implode(' ', $asset['errors']['messages'] ?? []) ?: null);
        }

        $playbackId = null;

        foreach ($asset['playback_ids'] ?? [] as $playback) {
            if (($playback['policy'] ?? null) === 'public') {
                $playbackId = $playback['id'];
                break;
            }
        }

        if ($status !== 'ready' || $playbackId === null) {
            return new RemoteVideo(RemoteVideo::PROCESSING);
        }

        return new RemoteVideo(
            RemoteVideo::READY,
            hlsUrl: "https://stream.mux.com/$playbackId.m3u8",
            mp4Url: self::hasMp4($asset) ? "https://stream.mux.com/$playbackId/highest.mp4" : null,
            thumbnail: "https://image.mux.com/$playbackId/thumbnail.jpg",
            duration: isset($asset['duration']) ? (float)$asset['duration'] : null,
        );
    }

    public function delete(string $remoteId): void
    {
        try {
            $this->api('DELETE', '/' . rawurlencode($remoteId));
        } catch (Throwable $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        }
    }

    public function thumbnailUrl(string $thumbnail, float $time): string
    {
        return $thumbnail . '?' . http_build_query(['time' => round($time, 1), 'width' => 1920]);
    }

    public function webhookVideoId(string $body, array $headers): ?string
    {
        if (!self::verifySignature($headers['mux-signature'] ?? null, $body, $this->webhookSecret, 't', 'v1')) {
            return null;
        }

        $event = json_decode($body, true);

        // Asset events carry the asset; static rendition events name it
        $id = ($event['object']['type'] ?? null) === 'asset'
            ? $event['object']['id'] ?? null
            : $event['data']['asset_id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    private static function hasMp4(array $asset): bool
    {
        foreach ($asset['static_renditions']['files'] ?? [] as $file) {
            if (($file['name'] ?? null) === 'highest.mp4') {
                return ($file['status'] ?? $asset['static_renditions']['status'] ?? null) === 'ready';
            }
        }

        return false;
    }

    private function api(string $method, string $path, ?array $body = null): array
    {
        $payload = $this->request($method, self::API . $path, ['auth' => [$this->tokenId, $this->tokenSecret]], $body);

        return is_array($payload['data'] ?? null) ? $payload['data'] : [];
    }

    protected static function errorMessage(array $payload): ?string
    {
        $messages = $payload['error']['messages'] ?? [];

        return $messages ? 'Mux: ' . implode(' ', $messages) : null; // i18n-exempt: the service's own message
    }
}
