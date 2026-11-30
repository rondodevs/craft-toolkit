<?php

namespace rondodevs\toolkit\cp\screens;

use rondodevs\toolkit\Toolkit;

final class BlockPreviewScreen implements Screen
{
    public static function props(): array
    {
        return Toolkit::getInstance()->blockPreview->getResolvedSettings();
    }
}
