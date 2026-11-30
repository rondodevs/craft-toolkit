<?php

namespace rondodevs\toolkit\cp\screens;

use Craft;
use rondodevs\toolkit\Toolkit;

final class BlockPresetsScreen implements Screen
{
    public static function props(): array
    {
        $service = Toolkit::getInstance()->blockPresets;
        $settings = $service->getResolvedSettings();

        return [
            'enabled' => (bool)$settings['enabled'],
            'cards' => (bool)$settings['cards'],
            'fields' => $service->getFieldOptions(),
            'volumeId' => $settings['volumeId'],
            'volumes' => array_map(fn($volume) => [
                'id' => (int)$volume->id,
                'name' => $volume->name,
                'handle' => $volume->handle,
            ], Craft::$app->getVolumes()->getAllVolumes()),
            'status' => $service->getStatus(),
            'allowAdminChanges' => Craft::$app->getConfig()->getGeneral()->allowAdminChanges,
        ];
    }
}
