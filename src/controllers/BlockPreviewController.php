<?php

namespace rondodevs\toolkit\controllers;

use rondodevs\toolkit\cp\screens\BlockPreviewScreen;
use rondodevs\toolkit\Toolkit;
use yii\web\Response;

class BlockPreviewController extends ApiController
{
    public function actionSave(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            Toolkit::getInstance()->blockPreview->saveSettings([
                'enabled' => (bool)$this->body('enabled', false),
                'focusField' => (bool)$this->body('focusField', false),
                'highlight' => (bool)$this->body('highlight', false),
                'cards' => (string)$this->body('cards', ''),
            ]);

            return $this->asSaved('Block preview settings saved.', BlockPreviewScreen::props());
        }, 'Unable to save the block preview settings.');
    }
}
