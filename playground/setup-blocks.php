<?php
/**
 * The content model of dev-starter, the backend `nuxt-layers/playground` is built on, so that
 * playground runs against this Craft with the Toolkit's local code (plans/block-preview.md).
 *
 * Idempotent: creates what is missing, updates what is there (keeping the uids of field layout
 * elements, which Craft 5 stores content by), and recreates the demo entries every time.
 *
 *   ddev exec --dir /var/www/html/playground php setup-blocks.php
 *   ddev exec --dir /var/www/html/playground php craft project-config/rebuild
 *
 * The rebuild writes the YAML: this script runs outside a request, so Craft doesn't on its own.
 */

require __DIR__ . '/bootstrap.php';
require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\base\FieldInterface;
use craft\ckeditor\Field as CKEditor;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Assets;
use craft\fields\ButtonGroup;
use craft\fields\ContentBlock;
use craft\fields\Lightswitch;
use craft\fields\Link;
use craft\fields\Matrix;
use craft\fields\Number;
use craft\fields\PlainText;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Site;
use rondodevs\toolkit\fields\SeoField;

$app = Craft::$app;
$fieldsService = $app->getFields();
$entriesService = $app->getEntries();
$sitesService = $app->getSites();

$fail = fn(string $what, object $model) => throw new Exception("$what: " . json_encode($model->getErrors()));

// ---------------------------------------------------------------------------------------------
// Sites: the Nuxt playground's locales are Craft site handles (useCraftEntry sends `site: [locale]`)

$primary = $sitesService->getPrimarySite();
if ($primary->handle !== 'en') {
    $primary->handle = 'en';
    $primary->name = 'English';
    $primary->language = 'en-GB';
    $sitesService->saveSite($primary) or $fail('site en', $primary);
}

if (!$sitesService->getSiteByHandle('it')) {
    $it = new Site([
        'groupId' => $primary->groupId,
        'handle' => 'it',
        'name' => 'Italiano',
        'language' => 'it-IT',
        'hasUrls' => true,
        'baseUrl' => '$PRIMARY_SITE_URL/it/',
    ]);
    $sitesService->saveSite($it) or $fail('site it', $it);
}

// ---------------------------------------------------------------------------------------------
// Helpers

/** A field by handle: created, or updated (a different type keeps its id and uid) */
$field = function (string $class, string $handle, string $name, array $config = []) use ($fieldsService, $fail): FieldInterface {
    $existing = $fieldsService->getFieldByHandle($handle);

    if ($existing && !$existing instanceof $class) {
        $field = $fieldsService->createField(['type' => $class, 'id' => $existing->id, 'uid' => $existing->uid, 'handle' => $handle, 'name' => $name] + $config);
    } elseif ($existing) {
        $field = $existing;
        $field->name = $name;
        foreach ($config as $key => $value) {
            $field->$key = $value;
        }
    } else {
        $field = new $class(['handle' => $handle, 'name' => $name] + $config);
    }

    $fieldsService->saveField($field) or $fail($handle, $field);

    return $field;
};

/**
 * The elements of a layout tab for these fields: the ones already in the layout are kept (same uid,
 * so the content stays), the others are added. `[$field, 'handle']` overrides the handle.
 */
$elementsFor = function (?FieldLayout $layout, array $fields): array {
    $existing = [];
    foreach ($layout?->getCustomFieldElements() ?? [] as $element) {
        $existing[$element->getOriginalHandle()] = $element;
    }

    return array_map(function ($item) use ($existing) {
        [$field, $handle] = is_array($item) ? $item : [$item, null];
        $element = $existing[$field->handle] ?? new CustomField($field);
        $element->handle = $handle;

        return $element;
    }, $fields);
};

$singleTabLayout = function (?FieldLayout $layout, array $fields, string $type = Entry::class) use ($elementsFor): FieldLayout {
    $layout ??= new FieldLayout(['type' => $type]);
    $tab = $layout->getTabs()[0] ?? new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
    $tab->setElements($elementsFor($layout, $fields));
    $layout->setTabs([$tab]);

    return $layout;
};

/** A nested entry type (no title) with one tab of fields */
$entryType = function (string $handle, string $name, array $fields, string $icon) use ($entriesService, $singleTabLayout, $fail): EntryType {
    $type = $entriesService->getEntryTypeByHandle($handle)
        ?? new EntryType(['handle' => $handle, 'hasTitleField' => false]);
    $type->name = $name;
    $type->icon = $icon;
    $type->setFieldLayout($singleTabLayout($type->id ? $type->getFieldLayout() : null, $fields));
    $entriesService->saveEntryType($type) or $fail($handle, $type);

    return $type;
};

$matrix = fn(string $handle, string $name, array $entryTypes, string $button) => $field(Matrix::class, $handle, $name, [
    'entryTypes' => $entryTypes,
    // Inline: the block opens in place, where the Live Preview click takes the editor
    'viewMode' => Matrix::VIEW_MODE_BLOCKS,
    'createButtonLabel' => $button,
]);

// ---------------------------------------------------------------------------------------------
// Fields

$media = $fieldsService->getFieldByHandle('media');
$heading = $field(PlainText::class, 'heading', 'Heading');
$caption = $field(PlainText::class, 'caption', 'Caption');
$body = $field(CKEditor::class, 'body', 'Body', ['fullGraphqlData' => false]);
$text = $field(CKEditor::class, 'text', 'Text', ['fullGraphqlData' => false]);
$cover = $field(Assets::class, 'cover', 'Cover', ['sources' => $media->sources, 'defaultUploadLocationSource' => $media->defaultUploadLocationSource, 'maxRelations' => 1, 'allowedKinds' => ['image', 'video'], 'restrictFiles' => true]);
$customLink = $field(Link::class, 'customLink', 'Link', ['types' => ['entry', 'url', 'email', 'tel'], 'showLabelField' => true]);

$showTitle = $field(Lightswitch::class, 'showTitle', 'Show title', ['default' => true]);
$showHero = $field(Lightswitch::class, 'showHero', 'Show hero', ['default' => true]);
$showCaption = $field(Lightswitch::class, 'showCaption', 'Show caption');
$autoplay = $field(Lightswitch::class, 'autoplay', 'Autoplay');
$controls = $field(Lightswitch::class, 'controls', 'Controls', ['default' => true]);
$reversed = $field(Lightswitch::class, 'reversed', 'Reversed');

$mediaRatio = $field(ButtonGroup::class, 'mediaRatio', 'Media ratio', ['options' => [
    ['label' => 'Original', 'value' => 'original', 'default' => true],
    ['label' => 'Square', 'value' => '1:1', 'default' => false],
    ['label' => '4:5', 'value' => '4:5', 'default' => false],
    ['label' => '16:9', 'value' => '16:9', 'default' => false],
    ['label' => 'Custom', 'value' => 'custom', 'default' => false],
]]);
$mediaRatioCustomW = $field(Number::class, 'mediaRatioCustomW', 'Ratio width', ['min' => 1]);
$mediaRatioCustomH = $field(Number::class, 'mediaRatioCustomH', 'Ratio height', ['min' => 1]);

$linkItem = $entryType('linkItem', 'Link item', [$customLink], 'link');
$links = $matrix('links', 'Links', [$linkItem], 'New link');

$launcherItem = $entryType('launcherItem', 'Launcher item', [$heading, $caption, $media, $customLink], 'square');
$launcherItems = $matrix('launcherItems', 'Launcher items', [$launcherItem], 'New item');

// Grid: columns, each with its own blocks
$columnBlockText = $entryType('columnBlockText', 'Column Block Text', [$text], 'paragraph');
$columnBlockMedia = $entryType('columnBlockMedia', 'Column Block Media', [$media], 'image');
$columnBlocksField = $matrix('columnBlocks', 'Column Blocks', [$columnBlockText, $columnBlockMedia], 'New column block');
$columnEntryType = $entryType('columnBlocks', 'Column Blocks', [$columnBlocksField], 'table-columns');
$columns = $matrix('columns', 'Columns', [$columnEntryType], 'New column');

$blockText = $entryType('blockText', 'Block Text', [$heading, $showTitle, $body, $links], 'paragraph');
$blockMedia = $entryType('blockMedia', 'Block Media', [$media, $showCaption, $autoplay, $controls, $mediaRatio, $mediaRatioCustomW, $mediaRatioCustomH], 'image');
$blockTextMedia = $entryType('blockTextMedia', 'Block Text Media', [$body, $reversed, $media, $links], 'object-group');
$blockLauncher = $entryType('blockLauncher', 'Block Launcher', [$heading, $launcherItems], 'grip');
$blockGrid = $entryType('blockGrid', 'Block Grid', [$columns], 'grid');

$blocks = $matrix('blocks', 'Blocks', [$blockText, $blockMedia, $blockTextMedia, $blockLauncher, $blockGrid], 'New block');

// A second page builder in cards mode (each block opens in a slideout), for presets and the Live
// Preview click on card fields. Not rendered by the Nuxt playground (dev-starter doesn't have it).
$archiveBlocks = $field(Matrix::class, 'archiveBlocks', 'Archive blocks', [
    'entryTypes' => [$blockText, $blockMedia, $blockGrid],
    'viewMode' => Matrix::VIEW_MODE_CARDS,
    'createButtonLabel' => 'New archive block',
]);

// The hero is a Content Block: its GraphQL type is named after the field (heroPage_ContentBlock),
// the page reads it as `hero` (a handle override in the page's layout)
$heroField = $fieldsService->getFieldByHandle('heroPage');
$heroPage = $field(ContentBlock::class, 'heroPage', 'Hero', [
    'fieldLayout' => $singleTabLayout($heroField instanceof ContentBlock ? $heroField->getFieldLayout() : null, [$showHero, $heading, $body, $cover, $links], craft\elements\ContentBlock::class),
]);

$seo = $field(SeoField::class, 'seo', 'SEO');

// ---------------------------------------------------------------------------------------------
// The page: title, hero and blocks in Content, the existing Schema tab, SEO in its own tab

$page = $entriesService->getEntryTypeByHandle('pageDefault');
$pageLayout = $page->getFieldLayout();
$tabs = $pageLayout->getTabs();

$content = $tabs[0];
$title = array_values(array_filter($content->getElements(), fn($el) => !$el instanceof CustomField));
$content->setElements([...$title, ...$elementsFor($pageLayout, [[$heroPage, 'hero'], $blocks, $archiveBlocks])]);

$seoTab = array_values(array_filter($tabs, fn($tab) => $tab->name === 'SEO'))[0] ?? null;
if (!$seoTab) {
    $seoTab = new FieldLayoutTab(['name' => 'SEO', 'layout' => $pageLayout]);
    $tabs[] = $seoTab;
}
$seoTab->setElements($elementsFor($pageLayout, [$seo]));

$pageLayout->setTabs($tabs);
$page->setFieldLayout($pageLayout);
$entriesService->saveEntryType($page) or $fail('pageDefault', $page);

// Live Preview on the Nuxt playground (nuxt-layers: pnpm dev:playground), `/it/` for Italian
$section = $entriesService->getSectionByHandle('page');
$section->previewTargets = [[
    'label' => 'Nuxt playground',
    'urlFormat' => 'http://localhost:3000/{{ object.site.handle == "it" ? "it/" }}{{ object.slug == "homepage" ? "" : object.slug }}',
    'refresh' => false,
]];
// Pages on every site (a site added later isn't in the section's settings), at `/{slug}` as on the
// frontend, the homepage at the root
$siteSettings = $section->getSiteSettings();
foreach ($sitesService->getAllSites() as $site) {
    $siteSettings[$site->id] ??= new craft\models\Section_SiteSettings(['siteId' => $site->id, 'enabledByDefault' => true]);
    $siteSettings[$site->id]->hasUrls = true;
    $siteSettings[$site->id]->uriFormat = '{{ object.slug == "homepage" ? "__home__" : object.slug }}';
    $siteSettings[$site->id]->template = null;
}
$section->setSiteSettings($siteSettings);
$entriesService->saveSection($section) or $fail('page', $section);

// ---------------------------------------------------------------------------------------------
// GraphQL: the public schema with every read scope (a local playground only)

$gql = $app->getGql();
$readScopes = function (array $components) use (&$readScopes): array {
    $scopes = [];
    foreach ($components as $key => $value) {
        if (is_string($key) && str_ends_with($key, ':read')) {
            $scopes[] = $key;
        }
        if (is_array($value)) {
            $scopes = [...$scopes, ...$readScopes($value)];
        }
    }

    return $scopes;
};
$publicSchema = $gql->getPublicSchema();
$publicSchema->scope = array_values(array_unique($readScopes($gql->getAllSchemaComponents()['queries'])));
$gql->saveSchema($publicSchema) or $fail('public schema', $publicSchema);
$publicToken = $gql->getPublicToken();
$publicToken->enabled = true;
$gql->saveToken($publicToken) or $fail('public token', $publicToken);

// ---------------------------------------------------------------------------------------------
// Demo entries, recreated every time: the homepage and a page with every block type

$p = fn(string ...$paragraphs) => implode('', array_map(fn($text) => "<p>$text</p>", $paragraphs));
$link = fn(string $label, string $url) => ['type' => 'linkItem', 'fields' => ['customLink' => ['type' => 'url', 'value' => $url, 'label' => $label]]];

$blockTextData = fn(string $heading, string $body, array $links = []) => ['type' => 'blockText', 'fields' => [
    'heading' => $heading, 'showTitle' => true, 'body' => $body, 'links' => $links,
]];
$columnText = fn(string $html) => ['type' => 'columnBlockText', 'fields' => ['text' => $html]];
$column = fn(array ...$blocks) => ['type' => 'columnBlocks', 'fields' => ['columnBlocks' => $blocks]];

$demoPages = [
    'homepage' => [
        'title' => 'Homepage',
        'hero' => ['showHero' => true, 'heading' => 'Craft + Nuxt playground', 'body' => $p('Pages on the layers, with the Toolkit running locally.'), 'links' => [$link('Blocks demo', 'http://localhost:3000/blocks-demo')]],
        'blocks' => [
            $blockTextData('Welcome', $p('A text block on the homepage.')),
        ],
    ],
    'blocks-demo' => [
        'title' => 'Blocks demo',
        'archiveBlocks' => [
            $blockTextData('An archive card', $p('A text block in a cards-mode field.')),
            ['type' => 'blockGrid', 'fields' => ['columns' => [
                $column($columnText($p('<strong>Card grid.</strong> First column.'))),
                $column($columnText($p('Second column.'))),
            ]]],
        ],
        'hero' => ['showHero' => false],
        'blocks' => [
            $blockTextData('Intro', $p('A text block at the top level.', 'Click a block in Live Preview to open it in the editor.'), [$link('Craft', 'https://craftcms.com')]),
            ['type' => 'blockGrid', 'fields' => ['columns' => [
                $column($columnText($p('<strong>Left column.</strong> Text in the first column.'))),
                $column($columnText($p('<strong>Right column.</strong> Text in the second column.')), $columnText($p('Another block in the same column.'))),
            ]]],
            ['type' => 'blockTextMedia', 'fields' => ['body' => $p('Text next to media.'), 'reversed' => false, 'links' => [$link('Nuxt', 'https://nuxt.com')]]],
            ['type' => 'blockLauncher', 'fields' => ['heading' => 'Launcher', 'launcherItems' => [
                ['type' => 'launcherItem', 'fields' => ['heading' => 'First', 'caption' => 'The first item', 'customLink' => ['type' => 'url', 'value' => 'https://craftcms.com', 'label' => 'Open']]],
                ['type' => 'launcherItem', 'fields' => ['heading' => 'Second', 'caption' => 'The second item', 'customLink' => ['type' => 'url', 'value' => 'https://nuxt.com', 'label' => 'Open']]],
            ]]],
            ['type' => 'blockMedia', 'fields' => ['mediaRatio' => '16:9', 'showCaption' => true, 'controls' => true]],
            $blockTextData('Outro', $p('A text block after the others.')),
        ],
    ],
];

$elementsService = $app->getElements();
foreach ($demoPages as $slug => $data) {
    foreach (Entry::find()->section('page')->slug($slug)->status(null)->site('*')->unique()->all() as $old) {
        $elementsService->deleteElement($old, true);
    }

    $entry = new Entry([
        'sectionId' => $section->id,
        'typeId' => $page->id,
        'siteId' => $primary->id,
        'title' => $data['title'],
        'slug' => $slug,
        'authorId' => 1,
    ]);
    $entry->setFieldValue('hero', ['fields' => $data['hero']]);
    $entry->setFieldValue('blocks', $data['blocks']);
    $entry->setFieldValue('archiveBlocks', $data['archiveBlocks'] ?? []);
    $elementsService->saveElement($entry) or $fail("entry $slug", $entry);
}

// ---------------------------------------------------------------------------------------------
// Block presets (Toolkit → Block Presets), once their section is set up: recreated every time,
// one of them with a screenshot (a generated PNG), the others without

$presetsService = rondodevs\toolkit\Toolkit::getInstance()->blockPresets;
$presetSection = $presetsService->getSection();
$presetType = $presetsService->getEntryType();

if ($presetSection && $presetType) {
    foreach (Entry::find()->section($presetSection->handle)->status(null)->site('*')->unique()->all() as $old) {
        $elementsService->deleteElement($old, true);
    }

    // A flat image standing in for a screenshot, in the media volume
    $screenshotId = null;
    $volume = $app->getVolumes()->getVolumeByHandle('media');
    if ($volume) {
        $file = sys_get_temp_dir() . '/preset-two-columns.png';
        $image = imagecreatetruecolor(1280, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 245, 246, 248));
        imagefilledrectangle($image, 80, 120, 600, 680, imagecolorallocate($image, 203, 213, 225));
        imagefilledrectangle($image, 680, 120, 1200, 680, imagecolorallocate($image, 148, 163, 184));
        imagepng($image, $file);

        $asset = new craft\elements\Asset();
        $asset->tempFilePath = $file;
        $asset->filename = 'preset-two-columns.png';
        $asset->newFolderId = $app->getAssets()->getRootFolderByVolumeId($volume->id)->id;
        $asset->avoidFilenameConflicts = true;
        $asset->setScenario(craft\elements\Asset::SCENARIO_CREATE);
        $elementsService->saveElement($asset) or $fail('preset screenshot', $asset);
        $screenshotId = $asset->id;
    }

    $presets = [
        ['Text with links', 'Text', [
            $blockTextData('A title for this section', $p('A paragraph to replace.'), [$link('Read more', 'https://craftcms.com')]),
        ], null, 'blocks'],
        ['Two columns', 'Layout', [
            ['type' => 'blockGrid', 'fields' => ['columns' => [
                $column($columnText($p('<strong>First column.</strong> Text to replace.'))),
                $column($columnText($p('<strong>Second column.</strong> Text to replace.'))),
            ]]],
        ], $screenshotId, 'blocks'],
        ['Intro and launcher', 'Layout', [
            $blockTextData('Intro', $p('What these pages are about.')),
            ['type' => 'blockLauncher', 'fields' => ['heading' => 'Explore', 'launcherItems' => [
                ['type' => 'launcherItem', 'fields' => ['heading' => 'First', 'caption' => 'A caption']],
                ['type' => 'launcherItem', 'fields' => ['heading' => 'Second', 'caption' => 'A caption']],
            ]]],
        ], null, 'blocks'],
    ];

    // A preset of the cards-mode field, once Toolkit → Block Presets has it
    if ($presetType->getFieldLayout()->getFieldByHandle('archiveBlocks')) {
        $presets[] = ['Archive card', 'Archive', [
            $blockTextData('Archive title', $p('Text for an archive card.')),
        ], null, 'archiveBlocks'];
    }

    foreach ($presets as [$title, $group, $presetBlocks, $screenshot, $presetField]) {
        $preset = new Entry([
            'sectionId' => $presetSection->id,
            'typeId' => $presetType->id,
            'siteId' => $primary->id,
            'title' => $title,
            'authorId' => 1,
        ]);
        $preset->setFieldValue(rondodevs\toolkit\services\BlockPresetsService::GROUP_FIELD_HANDLE, $group);
        $preset->setFieldValue(rondodevs\toolkit\services\BlockPresetsService::SCREENSHOT_FIELD_HANDLE, $screenshot ? [$screenshot] : []);
        $preset->setFieldValue($presetField, $presetBlocks);
        $elementsService->saveElement($preset) or $fail("preset $title", $preset);
    }
}

$app->getProjectConfig()->saveModifiedConfigData();

echo "done\n";
