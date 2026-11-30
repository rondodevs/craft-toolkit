<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use rondodevs\toolkit\cp\screens\OrgSchemaScreen;
use rondodevs\toolkit\Toolkit;
use rondodevs\toolkit\ToolkitSections;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class OrgSchemaController extends ApiController
{
    protected array $actionPermissions = [
        'save' => ToolkitSections::EDITOR_PERMISSIONS['org-schema'],
        'preview' => ToolkitSections::EDITOR_PERMISSIONS['org-schema'],
        'logo' => ToolkitSections::EDITOR_PERMISSIONS['org-schema'],
    ];

    public function actionSave(): Response
    {
        $this->requirePostRequest();

        $entries = (array)$this->body('orgSchema', []);
        $orgSchema = Toolkit::getInstance()->orgSchema;

        $overrides = $orgSchema->getOverrides();

        foreach ($entries as $handle => $entry) {
            if (!isset($overrides[$handle]) || !is_array($entry)) {
                continue;
            }

            $id = $entry['logoAssetId'] ?? null;
            $existingId = $overrides[$handle]['entry']['logoAssetId'] ?? null;
            if ($id === null || $id === '') {
                // A hidden logo is absent from the editor's form.
                if ($existingId && OrgSchemaScreen::asset((int)$existingId) === null) {
                    $entries[$handle]['logoAssetId'] = $existingId;
                }

                continue;
            }

            if (!is_numeric($id) || ((int)$id !== (int)$existingId && OrgSchemaScreen::asset((int)$id) === null)) {
                throw new ForbiddenHttpException(Craft::t('toolkit', 'You cannot use this image.'));
            }
        }

        return $this->attempt(function() use ($orgSchema, $entries) {
            $orgSchema->saveOverrides($entries);
            Craft::$app->getGql()->flushCaches();
            Toolkit::getInstance()->kvCache->purgeAfterSave(['OrgSchema']);

            return $this->asSaved(Craft::t('toolkit', 'Org schema saved.'), OrgSchemaScreen::props());
        }, Craft::t('toolkit', 'Unable to save the org schema.'));
    }

    public function actionPreview(): Response
    {
        $this->requirePostRequest();
        $draft = (array)$this->body('draft', []);
        $logo = OrgSchemaScreen::asset((int)($draft['logoAssetId'] ?? 0));
        $draft['logoAssetId'] = $logo['id'] ?? null;

        return $this->attempt(
            fn() => $this->asJson(['nodes' => Toolkit::getInstance()->orgSchema->preview($draft)]),
            Craft::t('toolkit', 'Unable to preview this identity.'),
        );
    }

    /**
     * The logo picked in Craft's asset modal, as the screen shows it.
     */
    public function actionLogo(): Response
    {
        $this->requirePostRequest();
        $logo = OrgSchemaScreen::asset((int)$this->request->getRequiredBodyParam('id'));

        return $logo ? $this->asJson($logo) : $this->asFailure(Craft::t('toolkit', 'Choose an image.'));
    }
}
