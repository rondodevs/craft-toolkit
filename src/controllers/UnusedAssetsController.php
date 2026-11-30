<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use rondodevs\toolkit\cp\screens\UnusedAssetsScreen;
use rondodevs\toolkit\Toolkit;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class UnusedAssetsController extends ApiController
{
    public function actionFind(): Response
    {
        $this->requirePostRequest();

        return $this->asJson(UnusedAssetsScreen::result($this->volumeId(), (int)$this->body('page', 1)));
    }

    /**
     * Moves the ticked assets to the trash, if they are still unused, and lists the volume again.
     */
    public function actionTrash(): Response
    {
        $this->requirePostRequest();

        $volumeId = $this->volumeId();
        $trashed = Toolkit::getInstance()->unusedAssets->trash($volumeId, array_map('intval', (array)$this->body('assetIds', [])));

        return $this->asSuccess($trashed === 0
            ? Craft::t('toolkit', 'No assets moved to the trash.')
            : "$trashed assets moved to the trash. They can be restored from the trash in the Assets index.", [
            'result' => UnusedAssetsScreen::result($volumeId, (int)$this->body('page', 1)),
        ]);
    }

    private function volumeId(): int
    {
        $id = (int)$this->request->getRequiredBodyParam('volumeId');

        if (!Craft::$app->getVolumes()->getVolumeById($id)) {
            throw new NotFoundHttpException(Craft::t('toolkit', 'Volume not found.'));
        }

        return $id;
    }
}
