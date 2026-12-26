<?php

namespace rondodevs\toolkit\streamingvideo\providers;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use rondodevs\toolkit\compat\Asset;

/**
 * A video service that encodes and streams the videos instead of FFmpeg on this server
 * (shared hosting has neither FFmpeg nor a queue worker): Craft sends it the file's URL and
 * reads back the HLS playlist, the MP4 and the thumbnail.
 */
abstract class StreamProvider
{
    // A signed webhook older than this is refused, so a captured one can't be replayed
    private const WEBHOOK_TOLERANCE = 300;

    /** The value of the Encoding setting */
    abstract public static function handle(): string;

    /** The product name, as the service writes it */
    abstract public static function label(): string;

    abstract public function isConfigured(): bool;

    /**
     * Checks the credentials with a harmless request: throws with the service's message.
     */
    abstract public function test(): void;

    /**
     * Asks the service to fetch the file from its URL and encode it.
     *
     * @return string The service's id of the video
     */
    abstract public function upload(Asset $asset, string $url): string;

    abstract public function fetch(string $remoteId): RemoteVideo;

    /**
     * Deletes the service's copy; one that is already gone is fine.
     */
    abstract public function delete(string $remoteId): void;

    /**
     * The service's frame at $time, up to 1920px wide.
     */
    abstract public function thumbnailUrl(string $thumbnail, float $time): string;

    /**
     * The id of the video a webhook is about, or null when its signature doesn't check out
     * (or the event isn't about a video).
     *
     * @param array<string, string> $headers Lowercase names
     */
    abstract public function webhookVideoId(string $body, array $headers): ?string;

    /**
     * Checks a `t=…,v1=…`-style signature header: an HMAC-SHA256 of "{time}.{body}", the scheme of
     * both Cloudflare Stream and Mux, with their own key names.
     */
    protected static function verifySignature(?string $header, string $body, string $secret, string $timeKey, string $signatureKey): bool
    {
        if ($header === null || $secret === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            $parts[$key] = $value;
        }

        $time = (int)($parts[$timeKey] ?? 0);

        if (abs(time() - $time) > self::WEBHOOK_TOLERANCE || empty($parts[$signatureKey])) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', "$time.$body", $secret), $parts[$signatureKey]);
    }

    /**
     * A JSON request; a failure throws with the service's own error message when it sends one.
     *
     * @param array $options Guzzle options (auth, headers), merged with the JSON body
     */
    protected function request(string $method, string $url, array $options = [], ?array $body = null): array
    {
        $client = new Client(['timeout' => 20, 'connect_timeout' => 5]);

        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $client->request($method, $url, $options);
        } catch (RequestException $e) {
            $payload = json_decode((string)$e->getResponse()?->getBody(), true);

            throw new Exception(static::errorMessage(is_array($payload) ? $payload : []) ?? $e->getMessage(), $e->getResponse()?->getStatusCode() ?? 0, $e);
        }

        $payload = json_decode((string)$response->getBody(), true);

        return is_array($payload) ? $payload : [];
    }

    /**
     * The message in the service's error response, if any.
     */
    abstract protected static function errorMessage(array $payload): ?string;
}
