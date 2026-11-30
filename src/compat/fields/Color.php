<?php

namespace rondodevs\toolkit\compat\fields;

use rondodevs\toolkit\support\Compat;

/*
 * craft\fields\Color on Craft 5, CraftCms\Cms\Field\Color on Craft 6.
 *
 * On Craft 6 the legacy class is a subclass the yii2-adapter keeps for old
 * code, while Craft creates instances of the native one: `instanceof`, type
 * hints and class-level Yii events on the legacy class miss them. The Toolkit
 * uses this alias instead, which is always the class Craft instantiates.
 */
class_alias(Compat::isCraft6() ? \CraftCms\Cms\Field\Color::class : \craft\fields\Color::class, Color::class);

// Never runs: lets IDEs and Composer's classmap see the class
if (false) {
    class Color extends \craft\fields\Color
    {
    }
}
