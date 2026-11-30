<?php

namespace rondodevs\toolkit\compat\fields;

use rondodevs\toolkit\support\Compat;

/*
 * craft\fields\MissingField on Craft 5, CraftCms\Cms\Field\MissingField on Craft 6.
 *
 * On Craft 6 the legacy class is a subclass the yii2-adapter keeps for old
 * code, while Craft creates instances of the native one: `instanceof`, type
 * hints and class-level Yii events on the legacy class miss them. The Toolkit
 * uses this alias instead, which is always the class Craft instantiates.
 */
class_alias(Compat::isCraft6() ? \CraftCms\Cms\Field\MissingField::class : \craft\fields\MissingField::class, MissingField::class);

// Never runs: lets IDEs and Composer's classmap see the class
if (false) {
    class MissingField extends \craft\fields\MissingField
    {
    }
}
