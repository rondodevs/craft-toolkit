<?php

namespace rondodevs\toolkit\streamingvideo\providers;

/**
 * A video as a streaming service reports it.
 */
final readonly class RemoteVideo
{
    public const PROCESSING = 'processing';
    public const READY = 'ready';
    public const FAILED = 'failed';

    /**
     * @param string|null $thumbnail Base URL of the service's thumbnail, for StreamProvider::thumbnailUrl()
     */
    public function __construct(
        public string $state,
        public ?string $hlsUrl = null,
        public ?string $mp4Url = null,
        public ?string $thumbnail = null,
        public ?float $duration = null,
        public ?string $error = null,
    ) {
    }

    /**
     * What the status table keeps of it once it's ready.
     */
    public function toArray(): array
    {
        return [
            'hls' => $this->hlsUrl,
            'mp4' => $this->mp4Url,
            'thumbnail' => $this->thumbnail,
            'duration' => $this->duration,
        ];
    }
}
