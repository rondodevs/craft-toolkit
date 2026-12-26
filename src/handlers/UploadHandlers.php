<?php

namespace rondodevs\toolkit\handlers;

use Craft;
use craft\base\Element;
use craft\base\Field;
use craft\base\Model;
use craft\events\DefineFieldHtmlEvent;
use craft\events\DefineHtmlEvent;
use craft\events\ModelEvent;
use craft\events\ReplaceAssetEvent;
use craft\events\TemplateEvent;
use craft\services\Assets;
use craft\web\View;
use rondodevs\toolkit\compat\Asset;
use rondodevs\toolkit\compat\fields\Assets as AssetsField;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\Toolkit;
use yii\base\Event;
use yii\web\BadRequestHttpException;

class UploadHandlers
{
    /**
     * Before `AssetHandlers`: the average color is read from the optimized image, which is faster.
     */
    public static function register(): void
    {
        Event::on(
            Compat::eventClass(Asset::class),
            Element::EVENT_BEFORE_SAVE,
            static fn(ModelEvent $event) => Toolkit::getInstance()->uploads->handleUpload($event->sender)
        );

        $request = Craft::$app->getRequest();

        // Limits are for people: a command or an import knows what it's doing
        if ($request->getIsConsoleRequest()) {
            return;
        }

        Event::on(
            Compat::eventClass(Asset::class),
            Model::EVENT_AFTER_VALIDATE,
            static function (Event $event): void {
                /** @var Asset $asset */
                $asset = $event->sender;

                if ($asset->tempFilePath === null || $asset->getScenario() !== Asset::SCENARIO_CREATE) {
                    return;
                }

                if ($error = Toolkit::getInstance()->uploads->getSizeError($asset->tempFilePath, $asset->getFilename())) {
                    $asset->addError('tempFilePath', $error);
                }
            }
        );

        // "Replace file" ignores validation errors and answers as if it worked: stopped before it starts
        Event::on(
            Assets::class,
            Assets::EVENT_BEFORE_REPLACE_ASSET,
            static function (ReplaceAssetEvent $event): void {
                if ($error = Toolkit::getInstance()->uploads->getSizeError($event->replaceWith, $event->filename)) {
                    throw new BadRequestHttpException($error);
                }
            }
        );

        if ($request->getIsCpRequest()) {
            self::registerNotices();
        }
    }

    /**
     * The notice in the three places a file is uploaded from: Assets fields, the Assets index, and
     * "Replace file" on an asset's page.
     */
    private static function registerNotices(): void
    {
        Event::on(
            Compat::eventClass(AssetsField::class),
            Field::EVENT_DEFINE_INPUT_HTML,
            static function (DefineFieldHtmlEvent $event): void {
                /** @var AssetsField $field */
                $field = $event->sender;

                if (!$event->static && !$event->inline && $field->allowUploads) {
                    $event->html .= Toolkit::getInstance()->uploads->notice($field->restrictFiles ? $field->allowedKinds : null);
                }
            }
        );

        Event::on(
            Compat::eventClass(Asset::class),
            Element::EVENT_DEFINE_SIDEBAR_HTML,
            static function (DefineHtmlEvent $event): void {
                /** @var Asset $asset */
                $asset = $event->sender;
                $event->html .= Toolkit::getInstance()->uploads->notice([$asset->kind]);
            }
        );

        Event::on(
            View::class,
            View::EVENT_AFTER_RENDER_TEMPLATE,
            static function (TemplateEvent $event): void {
                if ($event->templateMode === View::TEMPLATE_MODE_CP && preg_match('#^assets/_index(\.twig)?$#', $event->template)) {
                    $index = '<div class="main element-index">';
                    $event->output = str_replace($index, $index . Toolkit::getInstance()->uploads->notice(), $event->output);
                }
            }
        );
    }
}
