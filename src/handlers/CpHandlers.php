<?php

namespace rondodevs\toolkit\handlers;

use Craft;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\events\TemplateEvent;
use craft\services\UserPermissions;
use craft\web\twig\variables\Cp;
use craft\web\View;
use rondodevs\toolkit\cp\screens\AdvancedScreen;
use rondodevs\toolkit\support\Compat;
use rondodevs\toolkit\ToolkitSections;
use rondodevs\toolkit\web\Island;
use yii\base\Event;

class CpHandlers
{
    public static function init(): void
    {
        if (!Compat::isCraft6()) {
            Event::on(
                View::class,
                View::EVENT_AFTER_RENDER_TEMPLATE,
                static function (TemplateEvent $event): void {
                    if ($event->templateMode !== View::TEMPLATE_MODE_CP
                        || $event->template !== '_components/utilities/ClearCaches.twig'
                        || !Craft::$app->getUser()->getIsAdmin()) {
                        return;
                    }

                    $event->output .= '<hr>' . Island::render('purge-caches', AdvancedScreen::props());
                },
            );
        }

        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function (RegisterUserPermissionsEvent $event): void {
                $permissions = [];

                foreach (ToolkitSections::EDITOR_PERMISSIONS as $section => $permission) {
                    $permissions[$permission] = ['label' => Craft::t('toolkit', 'Manage {section}', [
                        'section' => ToolkitSections::all()[$section]['label'],
                    ])];
                }

                $event->permissions[] = ['heading' => Craft::t('toolkit', 'Toolkit'), 'permissions' => $permissions];
            },
        );

        Event::on(
            Cp::class,
            Cp::EVENT_REGISTER_CP_NAV_ITEMS,
            static function (RegisterCpNavItemsEvent $event): void {
                $user = Craft::$app->getUser();

                foreach (ToolkitSections::EDITOR_PERMISSIONS as $section => $permission) {
                    if ($user->checkPermission($permission)) {
                        $item = ToolkitSections::all()[$section];
                        $event->navItems[] = [
                            'label' => $item['label'],
                            'url' => $item['route'],
                            'icon' => $item['icon'],
                        ];
                    }
                }

                if (!$user->getIsAdmin()) {
                    return;
                }

                $event->navItems[] = [
                    'label' => 'Toolkit', // i18n-exempt: the plugin's name
                    'url' => 'toolkit',
                    'subnav' => array_map(
                        static fn(array $item): array => [
                            'label' => $item['label'],
                            'url' => $item['route'],
                        ],
                        ToolkitSections::nav()
                    ),
                ];
            }
        );
    }
}
