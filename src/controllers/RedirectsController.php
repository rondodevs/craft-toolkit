<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use rondodevs\toolkit\cp\screens\RedirectsScreen;
use rondodevs\toolkit\Toolkit;
use rondodevs\toolkit\ToolkitSections;
use yii\web\Response;

class RedirectsController extends ApiController
{
    protected array $actionPermissions = [
        'save' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
        'delete' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
        'reorder' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
        'preview-import' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
        'import' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
        'export' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
        'test' => ToolkitSections::EDITOR_PERMISSIONS['redirects'],
    ];

    public function actionSave(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            $id = $this->body('id');
            $service = Toolkit::getInstance()->redirects;
            $saved = $service->save((array)$this->body('redirect', []), $id ? (int)$id : null);

            return $this->asSuccess(Craft::t('toolkit', 'Redirect saved.'), [
                'props' => RedirectsScreen::props(),
                'warnings' => $service->precedenceWarnings($saved),
            ]);
        }, Craft::t('toolkit', 'Unable to save the redirect.'));
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            $count = Toolkit::getInstance()->redirects->delete((array)$this->body('ids', []));

            return $this->asSaved($count === 1 ? Craft::t('toolkit', 'Redirect deleted.') : "$count redirects deleted.", RedirectsScreen::props());
        }, Craft::t('toolkit', 'Unable to delete the redirects.'));
    }

    public function actionReorder(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            Toolkit::getInstance()->redirects->reorder((array)$this->body('ids', []));

            return $this->asSaved(Craft::t('toolkit', 'Order saved.'), RedirectsScreen::props());
        }, Craft::t('toolkit', 'Unable to save the order.'));
    }

    public function actionSettings(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Admin changes are off in this environment: change it in development.'));
            }

            Toolkit::getInstance()->redirects->setAutoEnabled((bool)$this->body('auto', true));

            return $this->asSaved(Craft::t('toolkit', 'Settings saved.'), RedirectsScreen::props());
        }, Craft::t('toolkit', 'Unable to save the settings.'));
    }

    public function actionPreviewImport(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(
            fn() => $this->asJson(Toolkit::getInstance()->redirects->previewCsv((string)$this->body('csv', ''))),
            Craft::t('toolkit', 'Unable to preview the CSV.'),
        );
    }

    public function actionImport(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            $review = (string)$this->body('review', '');
            $result = Toolkit::getInstance()->redirects->importCsv((string)$this->body('csv', ''), $review);

            return $this->asSaved("{$result['added']} added, {$result['skipped']} skipped (already there, or invalid).", RedirectsScreen::props());
        }, Craft::t('toolkit', 'Unable to import the CSV.'));
    }

    public function actionExport(): Response
    {
        return Craft::$app->getResponse()->sendContentAsFile(Toolkit::getInstance()->redirects->exportCsv(), 'redirects.csv', [
            'mimeType' => 'text/csv',
        ]);
    }

    /**
     * Which redirect a URL gets, as the frontend would ask.
     */
    public function actionTest(): Response
    {
        $this->requirePostRequest();

        return $this->attempt(function() {
            $url = trim((string)$this->body('url', ''));
            $sites = Craft::$app->getSites();
            $site = $sites->getSiteById((int)$this->body('siteId')) ?? $sites->getPrimarySite();

            $service = Toolkit::getInstance()->redirects;
            if ($url === '' || strlen($url) > 2048) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Enter a URL or path up to 2,048 characters.'));
            }

            $url = $service->urlForSite($url, $site);
            $parts = parse_url($url);
            if (!isset($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
                throw new \InvalidArgumentException(Craft::t('toolkit', 'Enter a valid HTTP or HTTPS URL.'));
            }

            $trace = $service->trace($url, $site);

            return $this->asJson(['url' => $url, ...$trace]);
        }, Craft::t('toolkit', 'Unable to test the URL.'));
    }
}
