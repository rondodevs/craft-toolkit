<?php

namespace rondodevs\toolkit\cp\screens;

use Craft;
use craft\helpers\UrlHelper;
use rondodevs\toolkit\redirects\RedirectMatcher;
use rondodevs\toolkit\Toolkit;

final class RedirectsScreen implements Screen
{
    public static function props(): array
    {
        $service = Toolkit::getInstance()->redirects;
        $sites = Craft::$app->getSites()->getAllSites();

        return [
            'redirects' => array_map(static fn(array $redirect) => $redirect + [
                'pattern' => RedirectMatcher::isRegex($redirect['sourceUri']),
            ], $service->all()),
            // A list: Craft 6 keys getAllSites() by ID, which would encode as an object
            'sites' => array_values(array_map(static fn($site) => ['id' => $site->id, 'name' => $site->name, 'handle' => $site->handle], $sites)),
            'automaticSettings' => Craft::$app->getUser()->getIsAdmin() ? [
                'enabled' => $service->isAutoEnabled(),
                'editable' => Craft::$app->getConfig()->getGeneral()->allowAdminChanges,
            ] : null,
            'exportUrl' => UrlHelper::actionUrl('toolkit/redirects/export'),
        ];
    }
}
