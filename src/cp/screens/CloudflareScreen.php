<?php

namespace rondodevs\toolkit\cp\screens;

use craft\helpers\App;
use rondodevs\toolkit\services\CloudflareCacheRuleService;
use rondodevs\toolkit\support\EnvSuggestions;
use rondodevs\toolkit\Toolkit;
use rondodevs\toolkit\ToolkitSections;

final class CloudflareScreen implements Screen
{
    public static function props(): array
    {
        $toolkit = Toolkit::getInstance();
        $defaults = $toolkit->kvCache->getDefaultSettings();
        $overrides = $toolkit->kvCache->getOverrides();
        $resolved = $toolkit->kvCache->getResolvedSettings();
        $host = parse_url((string)$resolved['frontendUrl'], PHP_URL_HOST);

        return [
            'isDevMode' => App::devMode(),
            'settings' => [
                'cloudflareEnabled' => (bool)$resolved['cloudflareEnabled'],
                'cloudflareZoneId' => (string)$overrides['cloudflareZoneId'],
                'cloudflareApiToken' => (string)$overrides['cloudflareApiToken'],
            ],
            'defaults' => [
                'cloudflareZoneId' => $defaults['cloudflareZoneId'],
                'cloudflareApiToken' => $defaults['cloudflareApiToken'],
            ],
            'envVars' => EnvSuggestions::names(),
            'createTokenUrl' => $toolkit->cloudflareCacheRule->createTokenUrl(),
            'advancedUrl' => ToolkitSections::url('advanced'),
            'cacheRuleName' => CloudflareCacheRuleService::RULE_DESCRIPTION,
            // The rule for the Frontend URL's host, to create it by hand. The host may still
            // redirect (apex → www): the check and the Create button use the host after redirects.
            'cacheRuleExpression' => $host ? $toolkit->cloudflareCacheRule->buildExpression($host) : null,
        ];
    }
}
