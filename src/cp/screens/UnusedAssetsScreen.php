<?php

namespace rondodevs\toolkit\cp\screens;

use Craft;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\services\UnusedAssetsService;
use rondodevs\toolkit\Toolkit;

final class UnusedAssetsScreen implements Screen
{
    public static function props(): array
    {
        $volumes = Craft::$app->getVolumes();
        $volume = $volumes->getVolumeByHandle('media') ?? $volumes->getAllVolumes()[0] ?? null;

        return [
            'volumes' => array_map(static fn($v) => ['label' => $v->name, 'value' => $v->id], $volumes->getAllVolumes()),
            'volumeId' => $volume?->id,
            'usedWhen' => UnusedAssetsService::usedWhen(),
            'pageSize' => UnusedAssetsService::PAGE_SIZE,
        ];
    }

    /**
     * The unused assets of a volume, as the list shows them.
     */
    public static function result(int $volumeId, int $page = 1): array
    {
        $service = Toolkit::getInstance()->unusedAssets;
        $formatter = Craft::$app->getFormatter();

        $scan = $service->scan($volumeId, $page);

        return [
            'volumeName' => Craft::$app->getVolumes()->getVolumeById($volumeId)?->name,
            'total' => $scan['total'],
            'page' => $scan['page'],
            'assets' => array_map(static fn(Asset $asset) => [
                'id' => $asset->id,
                'title' => (string)$asset->title,
                'filename' => $asset->filename,
                'cpEditUrl' => $asset->getCpEditUrl(),
                'thumbUrl' => Craft::$app->getAssets()->getThumbUrl($asset, 60, 60),
                'size' => (int)$asset->size,
                'dateCreated' => $formatter->asDatetime($asset->dateCreated, 'short'),
            ], $scan['assets']),
        ];
    }
}
