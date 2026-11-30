<?php

namespace rondodevs\toolkit\services;

use Craft;
use rondodevs\toolkit\support\SettingsTable;
use rondodevs\toolkit\support\Sites;
use yii\base\Component;
use yii\db\Schema;

/**
 * Translation labels per site, edited in the CP and read by the frontend through GraphQL.
 * Every site has the same keys: a key added on one site is seeded from that site's value on the others.
 */
class StaticLabelsService extends Component
{
    private ?SettingsTable $table = null;

    private function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable('{{%toolkit_static_labels}}', [
            'siteHandle' => Schema::TYPE_STRING . ' NOT NULL',
            'labelsJson' => Schema::TYPE_TEXT,
            'latestStaticLabelsUpdate' => Schema::TYPE_DATETIME,
        ], 'static-labels.json', ['siteHandle' => 'idx_toolkit_static_labels_site_handle']);
    }

    /**
     * A label as stored and exposed: `value` repeats `singleValue` for older frontends.
     */
    private function normalizeLabel(array $row): ?array
    {
        $key = preg_replace('/\s+/', '', trim((string)($row['key'] ?? '')));

        if ($key === '') {
            return null;
        }

        $singleValue = trim((string)($row['singleValue'] ?? $row['value'] ?? ''));
        $zeroValue = trim((string)($row['zeroValue'] ?? ''));
        $manyValue = trim((string)($row['manyValue'] ?? ''));
        $mode = $row['mode'] ?? null;

        if ($mode !== 'plural' && $mode !== 'single') {
            $mode = ($zeroValue !== '' || $manyValue !== '') ? 'plural' : 'single';
        }

        return [
            'key' => $key,
            'mode' => $mode,
            'value' => $singleValue,
            'singleValue' => $singleValue,
            'zeroValue' => $zeroValue,
            'manyValue' => $manyValue,
            'translationPending' => ($row['translationPending'] ?? false) === true,
        ];
    }

    /**
     * @param array<string, array> $labelsBySite Site handle => label rows
     * @return array<string, array> Site handle => labels, every enabled site, the same keys on each
     */
    private function normalizeLabels(array $labelsBySite, bool $validate = false): array
    {
        $bySite = [];
        $seeds = [];

        foreach (Sites::enabled() as $handle => $site) {
            $bySite[$handle] = [];

            foreach ((array)($labelsBySite[$handle] ?? []) as $row) {
                $label = is_array($row) ? $this->normalizeLabel($row) : null;

                if ($label !== null) {
                    if ($validate && isset($bySite[$handle][$label['key']])) {
                        throw new \InvalidArgumentException("Duplicate label key \"{$label['key']}\" on {$site->name}.");
                    }

                    $bySite[$handle][$label['key']] = $label;
                    // A key missing on another site starts from the first site's label
                    $seeds[$label['key']] ??= $label;
                }
            }
        }

        return array_map(
            static fn(array $labels) => array_values(array_map(static fn(array $seed) => $labels[$seed['key']] ?? array_replace($seed, ['translationPending' => true]), $seeds)),
            $bySite,
        );
    }

    /**
     * @return array<string, array{labels: array, latestStaticLabelsUpdate: ?string}>
     */
    public function getOverrides(): array
    {
        $rows = $this->table()->rows();
        $stored = [];

        if ($rows !== []) {
            foreach ($rows as $row) {
                $stored[$row['siteHandle']] = [
                    'labels' => json_decode((string)($row['labelsJson'] ?? '[]'), true) ?: [],
                    'latestStaticLabelsUpdate' => $row['latestStaticLabelsUpdate'] ?? null,
                ];
            }
        } else {
            $file = $this->table()->readFile() ?? [];
            $stored = $file['sites'] ?? $file;
        }

        $labels = $this->normalizeLabels(array_map(static fn($site) => $site['labels'] ?? [], $stored));

        return array_map(static fn(string $handle) => [
            'labels' => $labels[$handle],
            'latestStaticLabelsUpdate' => $stored[$handle]['latestStaticLabelsUpdate'] ?? null,
        ], array_combine(array_keys($labels), array_keys($labels)));
    }

    public function getResolvedStaticLabels(): array
    {
        $overrides = $this->getOverrides();

        return [
            'sites' => array_values(array_map(static fn($site) => [
                'siteHandle' => $site->handle,
                'siteName' => $site->name,
                ...$overrides[$site->handle],
            ], Sites::enabled())),
        ];
    }

    public function getResolvedLabelsForSite(string $siteHandle): array
    {
        $site = Sites::requireEnabled($siteHandle, 'static labels'); // i18n-exempt: names the API in an exception

        return [
            'siteHandle' => $site->handle,
            'siteName' => $site->name,
            ...$this->getOverrides()[$site->handle],
        ];
    }

    /**
     * @param array<string, array> $labelsBySite Site handle => rows of key, mode, singleValue, zeroValue, manyValue
     */
    public function saveOverrides(array $labelsBySite): array
    {
        $sites = Sites::enabled();
        foreach ($sites as $handle => $site) {
            if (!is_array($labelsBySite[$handle] ?? null)) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Provide the labels for every enabled site.'));
            }
        }

        $labels = $this->normalizeLabels($labelsBySite, true);
        $timestamp = SettingsTable::now();

        if (!$this->table()->isAvailable()) {
            $this->table()->updateFile(function() use ($labels, $timestamp): array {
                $file = $this->table()->readFile() ?? [];
                $stored = $file['sites'] ?? $file;
                foreach ($labels as $handle => $siteLabels) {
                    $stored[$handle] = [
                        'labels' => $siteLabels,
                        'latestStaticLabelsUpdate' => $siteLabels === [] ? null : $timestamp,
                    ];
                }

                return ['sites' => $stored];
            });

            return $this->getResolvedStaticLabels();
        }

        $this->table()->saveRows('siteHandle', static fn() => array_map(static fn(array $siteLabels) => [
            'labelsJson' => json_encode($siteLabels, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'latestStaticLabelsUpdate' => $siteLabels === [] ? null : $timestamp,
        ], $labels));

        return $this->getResolvedStaticLabels();
    }
}
