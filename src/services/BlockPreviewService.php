<?php

namespace rondodevs\toolkit\services;

use rondodevs\toolkit\support\Normalize;
use rondodevs\toolkit\support\SettingsTable;
use yii\base\Component;
use yii\db\Schema;

/**
 * Clickable blocks in Live Preview: a block clicked on the frontend (layer-craft's `v-craft-block`)
 * opens in the editor (app/utils/blockPreview.ts). These settings reach the CP app as
 * `window.toolkitBlockPreview`. Plan: plans/block-preview.md.
 */
class BlockPreviewService extends Component
{
    /** A card clicked in the preview opens in its slideout, or nothing happens */
    public const CARDS_SLIDEOUT = 'slideout';
    public const CARDS_NONE = 'none';

    private ?SettingsTable $table = null;

    private function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable('{{%toolkit_block_preview_settings}}', [
            'enabled' => Schema::TYPE_BOOLEAN,
            'focusField' => Schema::TYPE_BOOLEAN,
            'highlight' => Schema::TYPE_BOOLEAN,
            'cards' => Schema::TYPE_STRING,
        ], 'block-preview-settings.json');
    }

    public function getDefaultSettings(): array
    {
        return [
            'enabled' => true,
            'focusField' => true,
            'highlight' => true,
            'cards' => self::CARDS_SLIDEOUT,
        ];
    }

    public function getResolvedSettings(): array
    {
        $defaults = $this->getDefaultSettings();
        $row = $this->table()->first() ?? [];

        return [
            'enabled' => Normalize::bool($row['enabled'] ?? null) ?? $defaults['enabled'],
            'focusField' => Normalize::bool($row['focusField'] ?? null) ?? $defaults['focusField'],
            'highlight' => Normalize::bool($row['highlight'] ?? null) ?? $defaults['highlight'],
            'cards' => in_array($row['cards'] ?? null, [self::CARDS_SLIDEOUT, self::CARDS_NONE], true) ? $row['cards'] : $defaults['cards'],
        ];
    }

    public function saveSettings(array $settings): array
    {
        $this->table()->put([
            'enabled' => (bool)($settings['enabled'] ?? false),
            'focusField' => (bool)($settings['focusField'] ?? false),
            'highlight' => (bool)($settings['highlight'] ?? false),
            'cards' => ($settings['cards'] ?? null) === self::CARDS_NONE ? self::CARDS_NONE : self::CARDS_SLIDEOUT,
        ]);

        return $this->getResolvedSettings();
    }
}
