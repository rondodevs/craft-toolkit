<?php

namespace rondodevs\toolkit\handlers;

use craft\events\ModelEvent;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\Toolkit;
use yii\base\Event;
use rondodevs\toolkit\support\Compat;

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

                // Skip if not a new asset and file hasn't changed
                if (!empty($asset->getFieldValue('averageColor'))) {
                    return;
                }

                $color = $averageColor->calculate($asset);

                if ($color !== null) {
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
