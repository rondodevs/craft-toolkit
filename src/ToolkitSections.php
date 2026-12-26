<?php

namespace rondodevs\toolkit;

use Craft;
use craft\helpers\Cp;
use craft\helpers\UrlHelper;
use rondodevs\toolkit\cp\screens\AdvancedScreen;
use rondodevs\toolkit\cp\screens\AverageColorScreen;
use rondodevs\toolkit\cp\screens\BlockPresetsScreen;
use rondodevs\toolkit\cp\screens\BlockPreviewScreen;
use rondodevs\toolkit\cp\screens\CloudflareScreen;
use rondodevs\toolkit\cp\screens\FrontendScreen;
use rondodevs\toolkit\cp\screens\HealthScreen;
use rondodevs\toolkit\cp\screens\KvCacheScreen;
use rondodevs\toolkit\cp\screens\OrgSchemaScreen;
use rondodevs\toolkit\cp\screens\RedirectScreen;
use rondodevs\toolkit\cp\screens\RedirectsScreen;
use rondodevs\toolkit\cp\screens\SeoScreen;
use rondodevs\toolkit\cp\screens\SiteConfigScreen;
use rondodevs\toolkit\cp\screens\StaticLabelsScreen;
use rondodevs\toolkit\cp\screens\StreamingVideoScreen;
use rondodevs\toolkit\cp\screens\UnusedAssetsScreen;
use rondodevs\toolkit\cp\screens\UploadsScreen;
use rondodevs\toolkit\support\Compat;

/**
 * The plugin's CP sections (id, label, route, screen, icon, description): the CP nav's subnav,
 * the nav bar on each screen and the icon next to its heading. Sections with a `group` share
 * one nav item, as tabs above their screens.
 */
class ToolkitSections
{
    /**
     * Sidebar tools with permissions separate from the administrator-only Toolkit.
     */
    public const EDITOR_PERMISSIONS = [
        'redirects' => 'toolkit:manageRedirects',
        'static-labels' => 'toolkit:manageStaticLabels',
        'org-schema' => 'toolkit:manageOrgSchema',
    ];

    /** Nav items holding several sections as tabs. */
    public const GROUPS = [
        'assets' => ['icon' => 'image'],
        'blocks' => ['icon' => 'cubes'],
        'more' => ['icon' => 'broom'],
    ];

    public static function all(): array
    {
        return [
            'health' => [
                'label' => Craft::t('toolkit', 'Health'),
                'route' => 'toolkit/health',
                'screen' => HealthScreen::class,
                'icon' => 'heart-pulse',
                'description' => 'Checks that Craft, the frontend and Cloudflare are set up to work together: same cache API token, same backend, cache and purges on both sides, queue running.', // i18n-exempt: developer note, not shown in the CP
            ],
            'site-config' => [
                'label' => Craft::t('toolkit', 'Site Config'),
                'route' => 'toolkit/site-config',
                'screen' => SiteConfigScreen::class,
                'icon' => 'gear',
                'description' => 'CP-editable overrides for site name/URL on top of env defaults, exposed via GraphQL.', // i18n-exempt: developer note, not shown in the CP
            ],
            'frontend' => [
                'label' => Craft::t('toolkit', 'Frontend'),
                'route' => 'toolkit/frontend',
                'screen' => FrontendScreen::class,
                'icon' => 'sliders',
                'description' => 'The frontend\'s caches, redirects and llms.txt switched on and off from here, and Craft\'s address on the Docker network: the frontend only needs NUXT_PUBLIC_BACKEND_URL.', // i18n-exempt: developer note, not shown in the CP
            ],
            'kv-cache' => [
                'label' => Craft::t('toolkit', 'KV Cache'),
                'route' => 'toolkit/kv-cache',
                'screen' => KvCacheScreen::class,
                'icon' => 'database',
                'description' => 'Purge an external edge/KV cache (tags or full flush) when entries or assets change.', // i18n-exempt: developer note, not shown in the CP
            ],
            'cloudflare' => [
                'label' => Craft::t('toolkit', 'Cloudflare'),
                'route' => 'toolkit/cloudflare',
                'screen' => CloudflareScreen::class,
                'icon' => 'cloud',
                'description' => 'Purge the Cloudflare edge cache after every KV cache purge.', // i18n-exempt: developer note, not shown in the CP
            ],
            'static-labels' => [
                'label' => Craft::t('toolkit', 'Static Labels'),
                'route' => 'toolkit-static-labels',
                'screen' => StaticLabelsScreen::class,
                'icon' => 'tags',
                'description' => 'CP-editable label overrides per site, exposed via GraphQL.', // i18n-exempt: developer note, not shown in the CP
            ],
            'uploads' => [
                'group' => 'assets',
                'label' => Craft::t('toolkit', 'Uploads'),
                'route' => 'toolkit/uploads',
                'screen' => UploadsScreen::class,
                'icon' => 'upload',
                'description' => 'Size limits per type of file, and images optimized for the web when they are uploaded.', // i18n-exempt: developer note, not shown in the CP
            ],
            'average-color' => [
                'group' => 'assets',
                'label' => Craft::t('toolkit', 'Average Color'),
                'route' => 'toolkit/average-color',
                'screen' => AverageColorScreen::class,
                'icon' => 'palette',
                'description' => 'Enable and configure automatic average-color calculation on image assets, per volume.', // i18n-exempt: developer note, not shown in the CP
            ],
            'block-presets' => [
                'group' => 'blocks',
                'label' => Craft::t('toolkit', 'Block Presets'),
                'route' => 'toolkit/block-presets',
                'screen' => BlockPresetsScreen::class,
                'icon' => 'cubes',
                'description' => 'Ready-made blocks editors add to a Matrix field in one click, from an "Add preset" button next to "New block".', // i18n-exempt: developer note, not shown in the CP
            ],
            'block-preview' => [
                'group' => 'blocks',
                'label' => Craft::t('toolkit', 'Block Preview'),
                'route' => 'toolkit/block-preview',
                'screen' => BlockPreviewScreen::class,
                'icon' => 'arrow-pointer',
                'description' => 'Clickable blocks in Live Preview: a block clicked on the frontend opens in the editor. Needs layer-craft\'s v-craft-block on the blocks.', // i18n-exempt: developer note, not shown in the CP
            ],
            'redirects' => [
                'label' => Craft::t('toolkit', 'Redirects'),
                'route' => 'toolkit-redirects',
                'screen' => RedirectsScreen::class,
                'icon' => 'signs-post',
                'description' => 'Manage the URL redirects the frontend applies before rendering.', // i18n-exempt: developer note, not shown in the CP
            ],
            'org-schema' => [
                'label' => Craft::t('toolkit', 'Org Schema'),
                'route' => 'toolkit-org-schema',
                'screen' => OrgSchemaScreen::class,
                'icon' => 'sitemap',
                'description' => 'schema.org / Nuxt SEO structured data defaults, plus a field type for per-entry schema pieces.', // i18n-exempt: developer note, not shown in the CP
            ],
            'seo' => [
                'label' => Craft::t('toolkit', 'SEO'),
                'route' => 'toolkit/seo',
                'screen' => SeoScreen::class,
                'icon' => 'magnifying-glass',
                'description' => 'SEO field type with automatic titles, descriptions and images, robots, canonical and AI summary. Replaces Ether SEO.', // i18n-exempt: developer note, not shown in the CP
            ],
            'streaming-video' => [
                'group' => 'assets',
                'label' => Craft::t('toolkit', 'Streaming Video'),
                'route' => 'toolkit/streaming-video',
                'screen' => StreamingVideoScreen::class,
                'icon' => 'circle-play',
                'description' => 'Encodes video assets to HLS in the queue and exposes them via GraphQL. Needs CRAFT_STREAMING_VIDEO=true.', // i18n-exempt: developer note, not shown in the CP
            ],
            'unused-assets' => [
                'group' => 'assets',
                'label' => Craft::t('toolkit', 'Unused Assets'),
                'route' => 'toolkit/unused-assets',
                'screen' => UnusedAssetsScreen::class,
                'icon' => 'trash',
                'description' => 'Finds the assets of a volume that no content uses, and moves them to the trash.', // i18n-exempt: developer note, not shown in the CP
            ],
            ...(Compat::isCraft6() ? ['advanced' => [
                'group' => 'more',
                'label' => Craft::t('toolkit', 'Purge caches'),
                'route' => 'toolkit/advanced',
                'screen' => AdvancedScreen::class,
                'icon' => 'broom',
                'description' => 'Emergency purge of every cache layer: Craft, the KV cache and Cloudflare.', // i18n-exempt: developer note, not shown in the CP
            ]] : []),
            'redirect' => [
                'group' => 'more',
                'label' => Craft::t('toolkit', 'Redirect settings'),
                'route' => 'toolkit/redirect',
                'screen' => RedirectScreen::class,
                'icon' => 'route',
                'description' => 'Controls where the site root ("/") sends visitors in production.', // i18n-exempt: developer note, not shown in the CP
            ],
        ];
    }

    /** A group's name in the nav, in the CP's language */
    private static function groupLabel(string $group): string
    {
        return match ($group) {
            'assets' => Craft::t('toolkit', 'Assets'),
            'blocks' => Craft::t('toolkit', 'Blocks'),
            default => Craft::t('toolkit', 'Advanced'),
        };
    }

    /**
     * The nav items: a section, or a group in place of its sections, linking to its first one.
     *
     * @return array<string, array{label: string, route: string, icon: string}>
     */
    public static function nav(): array
    {
        $items = [];

        foreach (array_diff_key(self::all(), self::EDITOR_PERMISSIONS) as $id => $section) {
            $group = $section['group'] ?? null;

            if ($group === null) {
                $items[$id] = ['label' => $section['label'], 'route' => $section['route'], 'icon' => $section['icon']];
            } elseif (!isset($items[$group])) {
                $items[$group] = ['label' => self::groupLabel($group)] + self::GROUPS[$group] + ['route' => $section['route']];
            }
        }

        return $items;
    }

    /**
     * The nav item a section is under: its group, or itself.
     */
    public static function navId(string $id): string
    {
        return self::all()[$id]['group'] ?? $id;
    }

    /**
     * The tabs of the section's group, none for a section on its own.
     *
     * @return array<int, array{id: string, label: string, url: string}>
     */
    public static function tabs(string $id): array
    {
        $group = self::all()[$id]['group'] ?? null;

        if ($group === null) {
            return [];
        }

        $tabs = [];

        foreach (self::all() as $sectionId => $section) {
            if (($section['group'] ?? null) === $group) {
                $tabs[] = ['id' => $sectionId, 'label' => $section['label'], 'url' => self::url($sectionId)];
            }
        }

        return $tabs;
    }

    public static function url(string $id): string
    {
        $route = match (true) {
            $id === 'advanced' && !Compat::isCraft6() => 'utilities/clear-caches',
            default => self::all()[$id]['route'] ?? 'toolkit',
        };
        return UrlHelper::cpUrl($route);
    }

    /**
     * The section's screen props, for the screen and after a save.
     */
    public static function props(string $id): array
    {
        return self::all()[$id]['screen']::props();
    }

    /**
     * The icon of a nav item: a section or a group.
     */
    public static function iconSvg(string $id): ?string
    {
        $icon = self::nav()[$id]['icon'] ?? self::all()[$id]['icon'] ?? null;
        return $icon ? Cp::iconSvg($icon) : null;
    }
}
