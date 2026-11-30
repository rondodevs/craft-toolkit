<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use rondodevs\toolkit\services\PurgeService;
use rondodevs\toolkit\Toolkit;
use yii\web\BadRequestHttpException;
use yii\web\Response;

class PurgeController extends ApiController
{
    /**
     * Emergency purge of Craft's caches, the KV cache and the whole Cloudflare zone, right away.
     */
    public function actionAll(): Response
    {
        $this->requirePostRequest();

        return $this->asResult(Toolkit::getInstance()->purge->purgeAll());
    }

    public function actionSelected(): Response
    {
        $this->requirePostRequest();

        $layers = $this->body('layers');
        if (!is_array($layers) || $layers === []) {
            throw new BadRequestHttpException(Craft::t('toolkit', 'Select at least one cache layer.'));
        }

        foreach ($layers as $layer) {
            if (!in_array($layer, PurgeService::LAYERS, true)) {
                throw new BadRequestHttpException(Craft::t('toolkit', 'Unknown cache layer.'));
            }
        }

        return $this->asResult(Toolkit::getInstance()->purge->purgeSelected($layers));
    }

    public function actionCraft(): Response
    {
        $this->requirePostRequest();

        return $this->asResult(Toolkit::getInstance()->purge->clearCraftCaches());
    }
}
