<?php

namespace rondodevs\toolkit\web;

use craft\helpers\Html;
use craft\helpers\Json;
use rondodevs\toolkit\support\Compat;

/**
 * Where a Vue component of the CP app mounts (app/main.ts), with the props it starts from.
 */
final class Island
{
    public static function render(string $name, array $props, array $attributes = []): string
    {
        // Craft 6's CP has no styles for the Craft 5 classes the app uses: app/styles/craft6-compat.css
        if (Compat::isCraft6()) {
            $attributes['class'] = trim(($attributes['class'] ?? '') . ' tk-c6');
        }

        return Html::tag('div', '', $attributes + [
            'data' => [
                'tk-app' => $name,
                'props' => Json::encode($props),
            ],
        ]);
    }
}
