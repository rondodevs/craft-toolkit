<?php

namespace rondodevs\toolkit\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use craft\web\Response;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\ToolkitSections;
use rondodevs\toolkit\web\Island;
use yii\web\NotFoundHttpException;

/**
 * The Toolkit's CP pages: each one the Vue screen of its section, with the nav bar.
 */
class ToolkitController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();

        return true;
    }

    public function actionIndex(): Response
    {
        $this->requireAdmin(false);

        return $this->redirect('toolkit/site-config');
    }

    public function actionEditorScreen(string $section): Response
    {
        $permission = ToolkitSections::EDITOR_PERMISSIONS[$section] ?? throw new NotFoundHttpException();
        $this->requirePermission($permission);

        $title = ToolkitSections::all()[$section]['label'];

        $response = $this->asCpScreen()->title($title);
        $helpInHeader = $response->hasMethod('additionalButtonsHtml');

        if ($helpInHeader) {
            $response->additionalButtonsHtml(Island::render('help', ['section' => $section, 'title' => $title]));
        }

        return $response->contentHtml(Island::render('screen', [
            'section' => $section,
            'navId' => $section,
            'title' => $title,
            'nav' => [],
            'helpInHeader' => $helpInHeader,
            'tabs' => [],
            'props' => ToolkitSections::props($section),
        ], ['data-tk-layout' => 'flat']));
    }

    public function actionScreen(string $section): Response
    {
        if (isset(ToolkitSections::EDITOR_PERMISSIONS[$section])) {
            $this->requirePermission(ToolkitSections::EDITOR_PERMISSIONS[$section]);

            return $this->redirect(ToolkitSections::url($section));
        }

        $this->requireAdmin(false);

        if ($section === 'advanced' && !Compat::isCraft6()) {
            return $this->redirect(ToolkitSections::url('advanced'));
        }

        $sections = ToolkitSections::all();
        $navItems = ToolkitSections::nav();

        // A group's own URL (toolkit/assets): its first tab
        if (!isset($sections[$section]) && isset(ToolkitSections::GROUPS[$section], $navItems[$section])) {
            return $this->redirect($navItems[$section]['route']);
        }

        if (!isset($sections[$section])) {
            throw new NotFoundHttpException(Craft::t('toolkit', 'Toolkit section not found.'));
        }

        $navId = ToolkitSections::navId($section);
        $screen = [
            'section' => $section,
            'navId' => $navId,
            'title' => $navItems[$navId]['label'],
            'tabs' => ToolkitSections::tabs($section),
            'props' => ToolkitSections::props($section),
        ];

        if ($this->request->getIsAjax() && $this->request->getAcceptsJson()) {
            return $this->asJson($screen);
        }

        $nav = [];

        foreach ($navItems as $id => $item) {
            $nav[] = [
                'id' => $id,
                'label' => $item['label'],
                'url' => UrlHelper::cpUrl($item['route']),
                'iconSvg' => ToolkitSections::iconSvg($id),
            ];
        }

        return $this->asCpScreen()
            ->title('Toolkit')
            ->selectedSubnavItem($navId)
            ->contentHtml(Island::render('screen', $screen + ['nav' => $nav]));
    }
}
