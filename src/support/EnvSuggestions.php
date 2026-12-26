<?php

namespace rondodevs\toolkit\support;

use craft\web\twig\variables\Cp;

/**
 * The `$VARS` Craft would suggest in an autosuggest field, for the CP app's EnvInput.
 */
final class EnvSuggestions
{
    /**
     * @return string[]
     */
    public static function names(): array
    {
        $names = [];

        // Craft 6: select optgroups, the variable is each option's value
        if (Compat::isCraft6()) {
            foreach (\CraftCms\Cms\Cp\SelectOptions::getEnvSuggestions() as $group) {
                foreach ($group['options'] ?? [] as $option) {
                    if (str_starts_with((string)($option['value'] ?? ''), '$')) {
                        $names[] = $option['value'];
                    }
                }
            }

            return $names;
        }

        foreach ((new Cp())->getEnvSuggestions() as $group) {
            foreach ($group['data'] ?? [] as $suggestion) {
                if (str_starts_with((string)($suggestion['name'] ?? ''), '$')) {
                    $names[] = $suggestion['name'];
                }
            }
        }

        return $names;
    }
}
