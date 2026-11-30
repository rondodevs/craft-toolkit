<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use rondodevs\toolkit\compat\fields\Matrix;
use rondodevs\toolkit\cp\screens\BlockPresetsScreen;
use rondodevs\toolkit\Toolkit;
use yii\web\Response;

class BlockPresetsController extends ApiController
{
    /** The "Add preset" modal: any editor, the service only returns the presets they can view */
    protected array $editorActions = ['presets'];

    public function actionSave(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            Toolkit::getInstance()->blockPresets->saveSettings([
                'enabled' => (bool)$this->body('enabled', false),
                'fieldIds' => (array)$this->body('fieldIds', []),
                'volumeId' => $this->body('volumeId'),
                'cards' => (bool)$this->body('cards', true),
            ]);

            return $this->asSaved(Craft::t('toolkit', 'Block preset settings saved.'), BlockPresetsScreen::props());
        }, Craft::t('toolkit', 'Unable to save the block preset settings.'));
    }

    /** Creates or updates the presets' section from the saved settings */
    public function actionSetUp(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(
            fn() => $this->asResult(Toolkit::getInstance()->blockPresets->setUp(), ['props' => BlockPresetsScreen::props()]),
            Craft::t('toolkit', 'Unable to set up the block presets.'),
        );
    }

    public function actionPresets(): Response
    {
        $field = Craft::$app->getFields()->getFieldById((int)$this->request->getRequiredParam('fieldId'));
        $siteId = (int)$this->request->getRequiredParam('siteId');

        if (!$field instanceof Matrix || !Craft::$app->getSites()->getSiteById($siteId)) {
            return $this->asFailure(Craft::t('toolkit', 'Unknown field or site.'));
        }

        return $this->attempt(fn() => $this->asSuccess('', [
            'presets' => Toolkit::getInstance()->blockPresets->getPresetsForField($field, $siteId, Craft::$app->getUser()->getIdentity()),
        ]), Craft::t('toolkit', 'Unable to load the block presets.'));
    }
}
