<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\base\ElementInterface;
use craft\base\FieldInterface;
use craft\elements\Entry;
use craft\elements\User;
use craft\enums\PropagationMethod;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\helpers\UrlHelper;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use rondodevs\toolkit\compat\fields\Assets;
use rondodevs\toolkit\compat\fields\Matrix;
use rondodevs\toolkit\compat\fields\PlainText;
use rondodevs\toolkit\support\Normalize;
use rondodevs\toolkit\support\SettingsTable;
use yii\base\Component;
use yii\db\Schema;

/**
 * Block presets: ready-made blocks an editor adds to a Matrix field in one click, next to "New
 * block". A preset is an entry of a section the Toolkit creates, with the same Matrix field as the
 * pages: editors build presets with Craft's own UI, and inserting one is Craft's paste of its
 * nested entries (app/utils/blockPresets.ts). Plan: plans/block-preview.md, "Presets".
 */
class BlockPresetsService extends Component
{
    public const SECTION_HANDLE = 'toolkitBlockPresets';
    public const ENTRY_TYPE_HANDLE = 'toolkitBlockPreset';
    public const GROUP_FIELD_HANDLE = 'toolkitPresetGroup';
    public const SCREENSHOT_FIELD_HANDLE = 'toolkitPresetScreenshot';

    private const DEFAULT_FIELD_HANDLE = 'blocks';
    private const DEFAULT_VOLUME_HANDLE = 'media';

    private ?SettingsTable $table = null;

    private function table(): SettingsTable
    {
        return $this->table ??= new SettingsTable('{{%toolkit_block_presets_settings}}', [
            'enabled' => Schema::TYPE_BOOLEAN,
            'fieldIds' => Schema::TYPE_TEXT,
            'volumeId' => Schema::TYPE_INTEGER,
            'cards' => Schema::TYPE_BOOLEAN,
        ], 'block-presets-settings.json');
    }

    public function getDefaultSettings(): array
    {
        $field = Craft::$app->getFields()->getFieldByHandle(self::DEFAULT_FIELD_HANDLE);
        $volume = Craft::$app->getVolumes()->getVolumeByHandle(self::DEFAULT_VOLUME_HANDLE);

        return [
            'enabled' => true,
            'fieldIds' => $field instanceof Matrix ? [$field->id] : [],
            'volumeId' => $volume?->id,
            'cards' => true,
        ];
    }

    public function getResolvedSettings(): array
    {
        $defaults = $this->getDefaultSettings();
        $row = $this->table()->first() ?? [];

        $fieldIds = is_string($row['fieldIds'] ?? null) ? json_decode($row['fieldIds'], true) : ($row['fieldIds'] ?? null);

        return [
            'enabled' => Normalize::bool($row['enabled'] ?? null) ?? $defaults['enabled'],
            'fieldIds' => is_array($fieldIds) ? $this->normalizeIds($fieldIds) : $defaults['fieldIds'],
            'volumeId' => isset($row['volumeId']) ? (int)$row['volumeId'] : $defaults['volumeId'],
            'cards' => Normalize::bool($row['cards'] ?? null) ?? $defaults['cards'],
        ];
    }

    public function saveSettings(array $settings): array
    {
        $this->table()->put([
            'enabled' => (bool)($settings['enabled'] ?? false),
            'fieldIds' => json_encode($this->normalizeIds((array)($settings['fieldIds'] ?? []))),
            'volumeId' => ($settings['volumeId'] ?? null) ? (int)$settings['volumeId'] : null,
            'cards' => (bool)($settings['cards'] ?? true),
        ]);

        return $this->getResolvedSettings();
    }

    /** @return int[] */
    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    public function getSection(): ?Section
    {
        return Craft::$app->getEntries()->getSectionByHandle(self::SECTION_HANDLE);
    }

    public function getEntryType(): ?EntryType
    {
        return Craft::$app->getEntries()->getEntryTypeByHandle(self::ENTRY_TYPE_HANDLE);
    }

    /**
     * The Matrix fields the presets' entry type has: only those can hold presets.
     *
     * @return int[]
     */
    public function getPresetFieldIds(): array
    {
        $layout = $this->getEntryType()?->getFieldLayout();

        return array_values(array_map(
            fn(FieldInterface $field) => (int)$field->id,
            array_filter($layout?->getCustomFields() ?? [], fn(FieldInterface $field) => $field instanceof Matrix),
        ));
    }

    /**
     * Whether the "Add preset" button goes on this field: presets on, the field chosen, in the
     * presets' entry type (otherwise there is nothing to insert), and in a view mode with Craft's
     * paste: inline blocks, or cards when the setting allows them (not the element index mode).
     */
    public function isFieldEnabled(FieldInterface $field): bool
    {
        $settings = $this->getResolvedSettings();

        return $settings['enabled']
            && $field instanceof Matrix
            && ($field->viewMode === Matrix::VIEW_MODE_BLOCKS || ($settings['cards'] && self::isCardsMode($field)))
            && in_array((int)$field->id, $settings['fieldIds'], true)
            && in_array((int)$field->id, $this->getPresetFieldIds(), true);
    }

    /** Cards, in a list or a grid: each block opens in a slideout */
    public static function isCardsMode(FieldInterface $field): bool
    {
        return $field instanceof Matrix && in_array($field->viewMode, [Matrix::VIEW_MODE_CARDS, Matrix::VIEW_MODE_CARDS_GRID], true);
    }

    /**
     * Every Matrix field, for the settings screen.
     *
     * @return array<int, array{id:int, handle:string, name:string, viewMode:string, selected:bool, inPresets:bool}>
     */
    public function getFieldOptions(): array
    {
        $selected = $this->getResolvedSettings()['fieldIds'];
        $inPresets = $this->getPresetFieldIds();
        $options = [];

        foreach (Craft::$app->getFields()->getAllFields() as $field) {
            if (!$field instanceof Matrix) {
                continue;
            }

            $options[] = [
                'id' => (int)$field->id,
                'handle' => $field->handle,
                'name' => $field->name,
                'viewMode' => $field->viewMode === Matrix::VIEW_MODE_BLOCKS ? 'blocks' : (self::isCardsMode($field) ? 'cards' : 'index'),
                'selected' => in_array((int)$field->id, $selected, true),
                'inPresets' => in_array((int)$field->id, $inPresets, true),
            ];
        }

        usort($options, fn(array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $options;
    }

    /**
     * Creates or updates the presets' fields, entry type and section from the settings: idempotent.
     * The layout keeps the elements already there (Craft 5 stores content by their uid). A project
     * config change, so it needs `allowAdminChanges`.
     *
     * @return array{success:bool, message:string}
     */
    public function setUp(): array
    {
        if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            return ['success' => false, 'message' => Craft::t('toolkit', 'Admin changes are disabled here: set up the presets where allowAdminChanges is on, then deploy the project config.')];
        }

        $settings = $this->getResolvedSettings();
        $fieldsService = Craft::$app->getFields();
        $entriesService = Craft::$app->getEntries();

        $matrixFields = array_values(array_filter(
            array_map(fn(int $id) => $fieldsService->getFieldById($id), $settings['fieldIds']),
            fn($field) => $field instanceof Matrix,
        ));

        if (!$matrixFields) {
            return ['success' => false, 'message' => Craft::t('toolkit', 'Choose at least one Matrix field first.')];
        }

        $group = $fieldsService->getFieldByHandle(self::GROUP_FIELD_HANDLE) ?? new PlainText([
            'handle' => self::GROUP_FIELD_HANDLE,
            'name' => 'Preset group', // i18n-exempt: a field the Toolkit creates
            'instructions' => 'Presets with the same group are shown together in the "Add preset" modal.', // i18n-exempt: a field the Toolkit creates
        ]);
        if (!$group->id && !$fieldsService->saveField($group)) {
            return ['success' => false, 'message' => Craft::t('toolkit', 'Unable to create the preset group field.')];
        }

        $screenshot = $fieldsService->getFieldByHandle(self::SCREENSHOT_FIELD_HANDLE) ?? new Assets([
            'handle' => self::SCREENSHOT_FIELD_HANDLE,
            'name' => 'Preset screenshot', // i18n-exempt: a field the Toolkit creates
            'instructions' => 'How the preset looks on the site, shown in the "Add preset" modal.', // i18n-exempt: a field the Toolkit creates
            'maxRelations' => 1,
            'restrictFiles' => true,
            'allowedKinds' => ['image'],
        ]);
        $volume = $settings['volumeId'] ? Craft::$app->getVolumes()->getVolumeById($settings['volumeId']) : null;
        if ($volume) {
            $screenshot->sources = ["volume:$volume->uid"];
            $screenshot->defaultUploadLocationSource = "volume:$volume->uid";
        }
        if (!$fieldsService->saveField($screenshot)) {
            return ['success' => false, 'message' => Craft::t('toolkit', 'Unable to create the preset screenshot field.')];
        }

        $entryType = $this->getEntryType() ?? new EntryType([
            'handle' => self::ENTRY_TYPE_HANDLE,
            'name' => 'Block preset', // i18n-exempt: an entry type the Toolkit creates
            'icon' => 'cubes',
        ]);
        $entryType->setFieldLayout($this->layout($entryType->id ? $entryType->getFieldLayout() : null, [$group, $screenshot, ...$matrixFields]));
        if (!$entriesService->saveEntryType($entryType)) {
            return ['success' => false, 'message' => Craft::t('toolkit', 'Unable to save the presets’ entry type: {error}', ['error' => implode(' ', $entryType->getFirstErrors())])];
        }

        $section = $this->getSection() ?? new Section([
            'handle' => self::SECTION_HANDLE,
            'name' => 'Block presets', // i18n-exempt: a section the Toolkit creates
            'type' => Section::TYPE_CHANNEL,
            'enableVersioning' => true,
            'propagationMethod' => PropagationMethod::All,
        ]);
        $section->setEntryTypes([$entryType]);

        // On every site, without URLs: presets are never pages of the site
        $siteSettings = $section->id ? $section->getSiteSettings() : [];
        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            $siteSettings[$site->id] ??= new Section_SiteSettings([
                'siteId' => $site->id,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]);
        }
        $section->setSiteSettings($siteSettings);

        if (!$entriesService->saveSection($section)) {
            return ['success' => false, 'message' => Craft::t('toolkit', 'Unable to save the presets’ section: {error}', ['error' => implode(' ', $section->getFirstErrors())])];
        }

        return ['success' => true, 'message' => Craft::t('toolkit', 'Block presets are set up: create them in Entries → Block presets.')];
    }

    /**
     * One tab: title, then the fields. Elements already in the layout are kept as they are.
     *
     * @param FieldInterface[] $fields
     */
    private function layout(?FieldLayout $layout, array $fields): FieldLayout
    {
        $layout ??= new FieldLayout(['type' => Entry::class]);

        $existing = [];
        foreach ($layout->getCustomFieldElements() as $element) {
            $existing[$element->getOriginalHandle()] = $element;
        }

        $title = array_values(array_filter(
            ($layout->getTabs()[0] ?? null)?->getElements() ?? [],
            fn($element) => $element instanceof EntryTitleField,
        ))[0] ?? new EntryTitleField();

        $tab = $layout->getTabs()[0] ?? new FieldLayoutTab(['name' => 'Preset', 'layout' => $layout]); // i18n-exempt: a tab the Toolkit creates
        $tab->setElements([
            $title,
            ...array_map(fn(FieldInterface $field) => $existing[$field->handle] ?? new CustomField($field), $fields),
        ]);
        $layout->setTabs([$tab]);

        return $layout;
    }

    /**
     * The presets an editor can add to a field, for the "Add preset" modal: the live presets with
     * blocks in that field, that the user can view, by group and title. `items` are the preset's
     * blocks in the format of Craft's clipboard (`copiedElements`), which the CP pastes.
     */
    public function getPresetsForField(FieldInterface $field, int $siteId, User $user): array
    {
        if (!$this->isFieldEnabled($field) || !$this->getSection()) {
            return [];
        }

        $elements = Craft::$app->getElements();
        $presets = [];

        /** @var Entry $preset */
        foreach (Entry::find()->section(self::SECTION_HANDLE)->siteId($siteId)->all() as $preset) {
            if (!$elements->canView($preset, $user)) {
                continue;
            }

            /** @var Entry[] $blocks */
            $blocks = Entry::find()->ownerId($preset->id)->fieldId($field->id)->siteId($siteId)->all();
            if (!$blocks) {
                continue;
            }

            $presets[] = [
                'id' => (int)$preset->id,
                'title' => (string)$preset->title,
                'group' => trim((string)$preset->getFieldValue(self::GROUP_FIELD_HANDLE)),
                'screenshot' => $this->screenshotUrl($preset),
                'editUrl' => $preset->getCpEditUrl(),
                'blockTypes' => array_values(array_unique(array_map(fn(Entry $block) => $block->getType()->name, $blocks))),
                'items' => array_map(fn(Entry $block) => [
                    'type' => Entry::class,
                    'id' => (int)$block->id,
                    'draftId' => null,
                    'revisionId' => null,
                    'fieldId' => (int)$field->id,
                    'ownerId' => (int)$preset->id,
                    'siteId' => $siteId,
                    'data' => ['entryTypeId' => (int)$block->typeId],
                ], $blocks),
            ];
        }

        usort($presets, fn(array $a, array $b) => [$a['group'] === '', $a['group'], $a['title']] <=> [$b['group'] === '', $b['group'], $b['title']]);

        return $presets;
    }

    /** A CP thumbnail: works on volumes without public URLs too */
    private function screenshotUrl(ElementInterface $preset): ?string
    {
        $asset = $preset->getFieldValue(self::SCREENSHOT_FIELD_HANDLE)?->one();

        return $asset ? Craft::$app->getAssets()->getThumbUrl($asset, 640, 400) : null;
    }

    /** For the settings screen */
    public function getStatus(): array
    {
        $section = $this->getSection();

        return [
            'sectionExists' => (bool)$section,
            'sectionUrl' => $section ? UrlHelper::cpUrl('entries/' . self::SECTION_HANDLE) : null,
            'presetCount' => $section ? (int)Entry::find()->section(self::SECTION_HANDLE)->status(null)->count() : 0,
        ];
    }
}
