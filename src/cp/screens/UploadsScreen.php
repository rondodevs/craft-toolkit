<?php

namespace rondodevs\toolkit\cp\screens;

use rondodevs\toolkit\Toolkit;

final class UploadsScreen implements Screen
{
    public static function props(): array
    {
        $service = Toolkit::getInstance()->uploads;

        return [
            'settings' => $service->getResolvedSettings(),
            'canOptimize' => $service->canOptimize(),
            'craftLimit' => (int)floor($service->getCraftLimit() / 1024 / 1024),
            'minQuality' => $service::MIN_QUALITY,
            'minDimension' => $service::MIN_DIMENSION,
            'candidates' => $service->getCandidates(),
            'lastRun' => $service->getLastRun(),
        ];
    }
}
