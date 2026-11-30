<?php

namespace rondodevs\toolkit\compat;

use rondodevs\toolkit\support\Compat;

/*
 * craft\elements\Asset on Craft 5, CraftCms\Cms\Asset\Elements\Asset on Craft 6.
 *
 * On Craft 6 the legacy class is a subclass the yii2-adapter keeps for old
 * code, while Craft creates instances of the native one: `instanceof`, type
 * hints and class-level Yii events on the legacy class miss them. The Toolkit
 * uses this alias instead, which is always the class Craft instantiates.
 */
class_alias(Compat::isCraft6() ? \CraftCms\Cms\Asset\Elements\Asset::class : \craft\elements\Asset::class, Asset::class);

// Never runs: lets IDEs and Composer's classmap see the class
if (false) {
    class Asset extends \craft\elements\Asset
    {
    }
}
