<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use rondodevs\toolkit\cp\screens\SeoScreen;
use rondodevs\toolkit\fields\SeoField;
use rondodevs\toolkit\seo\SchemaPieces;
use rondodevs\toolkit\Toolkit;
use Throwable;
use yii\web\Response;

class SeoController extends ApiController
{
    protected array $editorActions = ['image-preview', 'validate-schema'];

    /**
     * The social previews' image when the editor picks another one.
     */
    public function actionImagePreview(): Response
    {
        $this->requireAcceptsJson();

        $asset = Craft::$app->getAssets()->getAssetById((int)$this->request->getRequiredBodyParam('id'));

        if ($asset === null) {
            return $this->asJson(['image' => null]);
        }

        if (!Craft::$app->getElements()->canView($asset)) {
            throw new \yii\web\ForbiddenHttpException(Craft::t('toolkit', 'You cannot view this asset.'));
        }

        return $this->asJson(['image' => SeoField::previewImage($asset)]);
    }

    /**
     * The structured data rows as the editor has them, checked against
     * schema.org and Google's rich result rules.
     */
    public function actionValidateSchema(): Response
    {
        $this->requireAcceptsJson();

        $rows = $this->request->getBodyParam('rows');
        $results = [];

        // One by one: build() skips empty rows, the results stay keyed like the editor's rows
        foreach (is_array($rows) ? $rows : [] as $index => $row) {
            $result = SchemaPieces::validate(SchemaPieces::build([$row]))[0] ?? null;

            if ($result !== null) {
                $results[$index] = $result;
            }
        }

        return $this->asJson(['results' => (object)$results]);
    }

    public function actionMigrateEther(): Response
    {
        $this->requirePostRequest();
        $this->requireAdmin();

        try {
            $result = Toolkit::getInstance()->seo->migrateFromEther();
        } catch (Throwable $e) {
            return $this->asFailure($e->getMessage());
        }

        $count = count($result['migrated']);
        $message = $result['uninstalled']
            ? Craft::t('toolkit', 'Converted {count, plural, one{# field} other{# fields}} to Toolkit SEO and uninstalled Ether SEO.', ['count' => $count])
            : Craft::t('toolkit', 'Converted {count, plural, one{# field} other{# fields}} to Toolkit SEO.', ['count' => $count]);

        return $this->asSaved($message, SeoScreen::props());
    }
}
