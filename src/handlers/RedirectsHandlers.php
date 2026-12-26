<?php

namespace rondodevs\toolkit\handlers;

use Craft;
use craft\base\Element;
use craft\elements\Entry;
use craft\events\DefineHtmlEvent;
use craft\events\ModelEvent;
use craft\events\PluginEvent;
use craft\events\RegisterCacheOptionsEvent;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\services\Plugins;
use craft\services\ProjectConfig;
use craft\utilities\ClearCaches;
use craft\web\ErrorHandler;
use craft\events\ExceptionEvent;
use yii\web\NotFoundHttpException;
use rondodevs\toolkit\seo\EtherLegacy;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\Toolkit;
use rondodevs\toolkit\ToolkitSections;
use yii\base\Event;

/**
 * Automatic redirects when an element's URI changes, Ether SEO's redirects
 * kept when it's uninstalled, and the frontend's redirect cache in
 * Utilities → Caches.
 */
class RedirectsHandlers
{
    public static function register(): void
    {
        self::registerSiteNotFound();

        if (Craft::$app->getRequest()->getIsCpRequest()) {
            Event::on(
                Compat::eventClass(Entry::class),
                Entry::EVENT_DEFINE_SIDEBAR_HTML,
                self::addEntryNotice(...),
            );
        }

        Event::on(
            Element::class,
            Element::EVENT_BEFORE_SAVE,
            static function (ModelEvent $event): void {
                /** @var Element $element */
                $element = $event->sender;

                if ($element::hasUris()) {
                    Toolkit::getInstance()->redirects->rememberUri($element);
                }
            }
        );

        Event::on(
            Element::class,
            Element::EVENT_AFTER_SAVE,
            static function (ModelEvent $event): void {
                /** @var Element $element */
                $element = $event->sender;

                if ($element::hasUris()) {
                    Toolkit::getInstance()->redirects->redirectChangedUri($element);
                }
            }
        );

        // Also when the project config uninstalls it, before its tables are dropped
        Event::on(
            Plugins::class,
            Plugins::EVENT_BEFORE_UNINSTALL_PLUGIN,
            static function (PluginEvent $event): void {
                if ($event->plugin->handle === EtherLegacy::PLUGIN_HANDLE) {
                    Toolkit::getInstance()->redirects->importFromEther();
                }
            }
        );

        // With `ether/seo` already gone from Composer, as in a deploy, Craft has no plugin to send that
        // event for, and leaves its tables: imported when the project config drops it. When the event
        // was sent its table is gone by now, or its redirects are already here
        Craft::$app->getProjectConfig()->onRemove(
            ProjectConfig::PATH_PLUGINS . '.' . EtherLegacy::PLUGIN_HANDLE,
            static fn() => Toolkit::getInstance()->redirects->importFromEther(),
        );

        Event::on(
            ClearCaches::class,
            ClearCaches::EVENT_REGISTER_CACHE_OPTIONS,
            static function (RegisterCacheOptionsEvent $event): void {
                $event->options[] = [
                    'key' => 'toolkit-redirects',
                    'label' => Craft::t('toolkit', 'Frontend redirects'),
                    'info' => Craft::t('toolkit', 'The redirects the frontend has looked up and cached.'),
                    'action' => static fn() => Toolkit::getInstance()->redirects->purgeFrontend(),
                ];
            }
        );
    }

    private static function addEntryNotice(DefineHtmlEvent $event): void
    {
        /** @var Entry $entry */
        $entry = $event->sender;
        if ($entry->getIsRevision()) {
            return;
        }

        $published = $entry->getCanonical();
        if (!$published->id || $published->getIsDraft() || $published->getStatus() !== 'live' || !($url = $published->getUrl())) {
            return;
        }

        $toolkit = Toolkit::getInstance();
        if (!$toolkit->frontendConfig->getResolvedSettings()['redirects']) {
            return;
        }

        $redirect = $toolkit->redirects->resolve($url, $published->getSite());
        if ($redirect === null) {
            return;
        }

        $message = Html::encode(Craft::t('toolkit', 'Outgoing redirect ({code})', ['code' => $redirect['type']]));
        $destination = Html::tag('p', Html::encode($redirect['to']), ['class' => 'toolkitEntryRedirectDestination']);
        $link = '';
        if (Craft::$app->getUser()->checkPermission(ToolkitSections::EDITOR_PERMISSIONS['redirects'])) {
            $link = Html::tag('p', Html::a(
                Craft::t('toolkit', 'Open redirect'),
                UrlHelper::cpUrl('toolkit-redirects', ['redirect' => $redirect['id']]),
            ));
        }

        $event->html = Html::tag('section', Html::tag('h2', $message) . $destination . $link, [
            'class' => ['meta', 'warning', 'toolkitEntryRedirect'],
        ]) . $event->html;
    }

    /**
     * When Craft renders the site itself (not headless), a 404 follows the Toolkit's redirects,
     * as `@studio-fes/nuxt-craft-toolkit` does for a Nuxt frontend.
     */
    private static function registerSiteNotFound(): void
    {
        Event::on(
            ErrorHandler::class,
            ErrorHandler::EVENT_BEFORE_HANDLE_EXCEPTION,
            static function (ExceptionEvent $event): void {
                $request = Craft::$app->getRequest();

                if (
                    $request->getIsConsoleRequest()
                    || !$request->getIsSiteRequest()
                    || Craft::$app->getConfig()->getGeneral()->headlessMode
                ) {
                    return;
                }

                $exception = $event->exception;
                while (!$exception instanceof NotFoundHttpException && $exception?->getPrevious()) {
                    $exception = $exception->getPrevious();
                }

                if (!$exception instanceof NotFoundHttpException) {
                    return;
                }

                $match = Toolkit::getInstance()->redirects->resolveChain(
                    $request->getAbsoluteUrl(),
                    Craft::$app->getSites()->getCurrentSite(),
                );

                if ($match === null) {
                    return;
                }

                Craft::$app->getResponse()->redirect($match['to'], $match['type'])->send();
                Craft::$app->end();
            }
        );
    }
}
