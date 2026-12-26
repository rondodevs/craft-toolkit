<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use craft\helpers\Queue;
use rondodevs\toolkit\cp\screens\UploadsScreen;
use rondodevs\toolkit\jobs\OptimizeImagesJob;
use rondodevs\toolkit\Toolkit;
use yii\web\Response;

class UploadsController extends ApiController
{
    public function actionSave(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            Toolkit::getInstance()->uploads->saveSettings((array)$this->request->getBodyParams());

            return $this->asSaved(Craft::t('toolkit', 'Upload settings saved.'), UploadsScreen::props());
        }, Craft::t('toolkit', 'Unable to save the upload settings.'));
    }

    /**
     * Queues the optimization of the images already uploaded.
     */
    public function actionOptimize(): Response
    {
        $this->requirePostRequest();

        // An hour per batch: a large photo can take several seconds
        Queue::push(new OptimizeImagesJob(), ttr: 3600);

        return $this->asSuccess(Craft::t('toolkit', 'Optimization queued.'));
    }
}
