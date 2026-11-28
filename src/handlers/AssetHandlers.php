<?php

namespace rondodevs\toolkit\handlers;

use craft\events\ModelEvent;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\Toolkit;
use yii\base\Event;

class AssetHandlers
{
    public static function register(): void
    {
        Event::on(
            Compat::eventClass(Asset::class),
            Asset::EVENT_BEFORE_SAVE,
            static function (ModelEvent $event): void {
                /** @var Asset $asset */
                $asset = $event->sender;

                if ($asset->kind !== Asset::KIND_IMAGE) {
                    return;
                }

                $averageColor = Toolkit::getInstance()->averageColor;

                if (!$averageColor->appliesTo($asset)) {
                    return;
                }

                // A replacement has a temporary source even if the old asset already had a color.
                if ($asset->tempFilePath === null && !empty($asset->getFieldValue('averageColor'))) {
                    return;
                }

                $color = $averageColor->calculate($asset);

                if ($color !== null || $asset->tempFilePath !== null) {
                    $asset->setFieldValue('averageColor', $color);
                }
            }
        );

        // Video width/height (and duration, into `vduVideoDuration` when the
        // layout has it): replaces the Video Dimensions Universal plugin
        Event::on(
            Compat::eventClass(Asset::class),
            Asset::EVENT_AFTER_SAVE,
            static function (ModelEvent $event): void {
                /** @var Asset $asset */
                $asset = $event->sender;
                Toolkit::getInstance()->videoDimensions->handleAfterSave($asset);
            }
        );
    }
}
