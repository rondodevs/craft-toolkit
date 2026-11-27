<?php

namespace rondodevs\toolkit\compat;

use rondodevs\toolkit\support\Compat;

/*
 * craft\base\FieldInterface on Craft 5, CraftCms\Cms\Field\Contracts\FieldInterface
 * on Craft 6.
 *
 * On Craft 6 the legacy name points to the yii2-adapter's LegacyField, which
 * Craft's own (native) fields don't implement: type hints and `instanceof`
 * on it miss them. The native interface covers both, the Toolkit's fields too.
 */
class_alias(Compat::isCraft6() ? \CraftCms\Cms\Field\Contracts\FieldInterface::class : \craft\base\FieldInterface::class, FieldInterface::class);

// Never runs: lets IDEs and Composer's classmap see the interface
if (false) {
    interface FieldInterface extends \craft\base\FieldInterface
    {
    }
}
