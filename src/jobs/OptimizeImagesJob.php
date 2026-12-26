<?php

namespace rondodevs\toolkit\jobs;

use Craft;
use craft\base\Batchable;
use craft\db\QueryBatcher;
use craft\queue\BaseBatchedJob;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\Toolkit;
use Throwable;

/**
 * Optimizes the images already uploaded, a few at a time.
 */
class OptimizeImagesJob extends BaseBatchedJob
{
    public int $batchSize = 25;

    /** So far, over all the batches */
    public int $images = 0;
    public int $bytes = 0;

    /**
     * Every image, by ID: a list of the heavy ones only would get shorter while the job goes
     * through it, and the next batch would skip some.
     */
    protected function loadData(): Batchable
    {
        return new QueryBatcher(
            Asset::find()->kind(Asset::KIND_IMAGE)->status(null)->site('*')->unique()->orderBy(['elements.id' => SORT_ASC])
        );
    }

    protected function processItem(mixed $item): void
    {
        /** @var Asset $item */
        try {
            $saved = Toolkit::getInstance()->uploads->optimizeAsset($item);
        } catch (Throwable $e) {
            Craft::warning("Toolkit: couldn't optimize asset $item->id: {$e->getMessage()}", __METHOD__);

            return;
        }

        if ($saved > 0) {
            $this->images++;
            $this->bytes += $saved;
            Toolkit::getInstance()->uploads->saveRun($this->images, $this->bytes, false);
        }
    }

    protected function after(): void
    {
        Toolkit::getInstance()->uploads->saveRun($this->images, $this->bytes, true);
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('toolkit', 'Optimizing images for the web');
    }
}
