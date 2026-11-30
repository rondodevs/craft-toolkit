<?php

namespace rondodevs\toolkit\services;

use Craft;
use craft\db\Query;
use craft\db\Table;
use craft\elements\db\AssetQuery;
use craft\helpers\Db;
use DateTime;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\fields\SeoField;
use rondodevs\toolkit\streamingvideo\ConversionStatuses;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\Toolkit;
use yii\base\Component;

/**
 * Finds the assets of a volume that nothing uses, to move them to the trash.
 * Meant for volumes like `media`, where every file belongs to some content.
 *
 * "Used" is on the safe side: anything that might still need the file keeps it.
 */
class UnusedAssetsService extends Component
{
    // Recent uploads may be about to be attached to an entry
    public const MIN_AGE_HOURS = 24;

    // Rows shown and trashed in one go
    public const LIMIT = 500;
    public const PAGE_SIZE = 25;

    /**
     * Unused assets of the volume, oldest first.
     *
     * @param int[]|null $onlyIds Restrict to these assets (the ones ticked before trashing)
     * @return Asset[]
     */
    public function find(int $volumeId, ?array $onlyIds = null): array
    {
        return $this->query($volumeId, $onlyIds)->limit(self::LIMIT)->all();
    }

    /**
     * Total number of unused assets in the volume, past LIMIT too.
     */
    public function count(int $volumeId): int
    {
        return (int)$this->query($volumeId)->count();
    }

    /** @return array{total: int, page: int, assets: Asset[]} */
    public function scan(int $volumeId, int $page = 1): array
    {
        $query = $this->query($volumeId);

        $total = (int)(clone $query)->count();
        $page = max(1, min($page, (int)ceil($total / self::PAGE_SIZE)));

        return [
            'total' => $total,
            'page' => $page,
            'assets' => $query->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE)->all(),
        ];
    }

    /**
     * Moves the ticked assets to the trash, if they are still unused: they can
     * be restored from there until Craft's garbage collection removes them.
     *
     * @param int[] $assetIds
     * @return int Number of assets trashed
     */
    public function trash(int $volumeId, array $assetIds): int
    {
        if ($assetIds === []) {
            return 0;
        }

        $trashed = 0;

        foreach ($this->find($volumeId, $assetIds) as $asset) {
            if (Craft::$app->getElements()->deleteElement($asset)) {
                $trashed++;
            }
        }

        return $trashed;
    }

    /**
     * A sentence per reason an asset counts as used, for the screen.
     *
     * @return string[]
     */
    public static function usedWhen(): array
    {
        return [
            Craft::t('toolkit', 'It is related from any element, drafts, revisions and trashed entries included.'),
            Craft::t('toolkit', 'It is cited in rich text or a Link field (<code>{asset:ID}</code> reference tags).'),
            Craft::t('toolkit', 'It is a user photo, the Org Schema logo, or a video’s Streaming Video poster.'),
            Craft::t('toolkit', 'It is the social image of an SEO field, picked on an entry or as the field’s default.'),
            Craft::t('toolkit', 'It was uploaded less than {hours} hours ago.', ['hours' => self::MIN_AGE_HOURS]),
        ];
    }

    private function query(int $volumeId, ?array $onlyIds = null): AssetQuery
    {
        $query = Asset::find()
            ->volumeId($volumeId)
            ->site('*')
            ->unique()
            ->status(null)
            ->dateCreated('< ' . Db::prepareDateForDb(new DateTime('-' . self::MIN_AGE_HOURS . ' hours')));

        $referenced = $this->referencedIds();

        // Craft 6 element queries are Laravel query builders: no Yii array conditions
        if (Compat::isCraft6()) {
            $query
                ->whereNotIn('elements.id', static fn($relations) => $relations->select('targetId')->from('relations'))
                ->orderBy('elements.dateCreated')->orderBy('elements.id');

            if ($referenced !== []) {
                $query->whereNotIn('elements.id', $referenced);
            }
        } else {
            $query
                ->andWhere(['not in', 'elements.id', (new Query())->select(['targetId'])->from(Table::RELATIONS)])
                ->orderBy(['elements.dateCreated' => SORT_ASC, 'elements.id' => SORT_ASC]);

            if ($referenced !== []) {
                $query->andWhere(['not in', 'elements.id', $referenced]);
            }
        }

        if ($onlyIds !== null) {
            $query->id(array_map('intval', $onlyIds) ?: [0]);
        }

        return $query;
    }

    /**
     * Assets used without a relation: reference tags in content, user photos,
     * the Toolkit's own settings.
     *
     * @return int[]
     */
    private function referencedIds(): array
    {
        $ids = [];

        $overrides = Toolkit::getInstance()->orgSchema->getOverrides();

        // Rich text and Link fields store "{asset:12:url}" or "{asset:12@1:url}"
        $contents = (new Query())
            ->select(['content'])
            ->from(Table::ELEMENTS_SITES)
            ->where(['like', 'content', '{asset:'])
            ->column();

        foreach ($contents as $content) {
            preg_match_all('/\{asset:(\d+)/', (string)$content, $matches);
            array_push($ids, ...array_map('intval', $matches[1]));
        }

        array_push($ids, ...array_map('intval', (new Query())
            ->select(['photoId'])
            ->from(Table::USERS)
            ->where(['not', ['photoId' => null]])
            ->column()));

        // Org Schema logos, one per site
        array_walk_recursive($overrides, static function($value, $key) use (&$ids) {
            if ($key === 'logoAssetId' && is_numeric($value)) {
                $ids[] = (int)$value;
            }
        });

        array_push($ids, ...$this->seoImageIds());

        if (Craft::$app->getDb()->tableExists(ConversionStatuses::TABLE)) {
            array_push($ids, ...array_map('intval', (new Query())
                ->select(['posterAssetId'])
                ->from(ConversionStatuses::TABLE)
                ->where(['not', ['posterAssetId' => null]])
                ->column()));
        }

        return array_values(array_unique($ids));
    }

    /**
     * Social images of SEO fields: kept in the field's value as `imageId`, with no relation.
     * Every `imageId` in content counts, also from other SEO fields (Ether SEO keeps its images
     * as `social.*.imageId`): an asset kept by mistake is better than one trashed while in use.
     *
     * @return int[]
     */
    private function seoImageIds(): array
    {
        $ids = [];

        $contents = (new Query())
            ->select(['content'])
            ->from(Table::ELEMENTS_SITES)
            ->where(['like', 'content', '"imageId"'])
            ->column();

        foreach ($contents as $content) {
            $values = json_decode((string)$content, true);
            if (!is_array($values)) {
                continue;
            }

            array_walk_recursive($values, static function($value, $key) use (&$ids) {
                if ($key === 'imageId' && is_numeric($value)) {
                    $ids[] = (int)$value;
                }
            });
        }

        // The image a field falls back on, in its settings
        foreach (Craft::$app->getFields()->getAllFields() as $field) {
            if ($field instanceof SeoField && $field->defaultImageId() !== null) {
                $ids[] = $field->defaultImageId();
            }
        }

        return $ids;
    }
}
