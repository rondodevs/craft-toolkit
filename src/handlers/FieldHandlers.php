<?php

namespace rondodevs\toolkit\handlers;

use Craft;
use craft\base\Field;
use craft\elements\Entry;
use craft\events\DefineFieldHtmlEvent;
use craft\events\RegisterComponentTypesEvent;
use craft\fields\linktypes\Email;
use craft\services\Fields;
use rondodevs\toolkit\compat\fields\Link;
use rondodevs\toolkit\compat\fields\Matrix;
use rondodevs\toolkit\services\BlockPresetsService;
use rondodevs\toolkit\Toolkit;
use rondodevs\toolkit\fields\EmailLinkType;
use rondodevs\toolkit\fields\OrgSchemaField;
use rondodevs\toolkit\fields\SeoField;
use rondodevs\toolkit\web\Island;
use yii\base\Event;
use rondodevs\toolkit\support\Compat;

class FieldHandlers
{
    public static function register(): void
    {
        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            static function (RegisterComponentTypesEvent $event): void {
                $event->types[] = OrgSchemaField::class;
                $event->types[] = SeoField::class;
            }
        );

        // On every request: the label of an email link is its address, its subject and body left out
        Event::on(
            Compat::eventClass(Link::class),
            Link::EVENT_REGISTER_LINK_TYPES,
            static function (RegisterComponentTypesEvent $event): void {
                $event->types = array_map(fn(string $type) => $type === Email::class ? EmailLinkType::class : $type, $event->types);
            }
        );

        if (Craft::$app->getRequest()->getIsCpRequest()) {
            // Subject and body for email links, in Craft's own URL suffix (`?subject=…&body=…`) when the field has
            // "URL Suffix", in the link's value otherwise (EmailLinkType): the link's `url` carries them everywhere, GraphQL included
            Event::on(
                Compat::eventClass(Link::class),
                Field::EVENT_DEFINE_INPUT_HTML,
                static function (DefineFieldHtmlEvent $event): void {
                    /** @var Link $field */
                    $field = $event->sender;

                    if ($event->inline || !in_array('email', $field->types, true)) {
                        return;
                    }

                    $event->html .= Island::render('email-link', [
                        'inputId' => Craft::$app->getView()->namespaceInputId($field->getInputId()),
                        'types' => array_values($field->types),
                        'maxLength' => $field->maxLength,
                    ]);
                }
            );

            // "Add preset" next to Matrix's "New block", on the fields chosen in Toolkit → Block Presets
            // (inline or cards mode: BlockPresetsService::isFieldEnabled())
            Event::on(
                Compat::eventClass(Matrix::class),
                Field::EVENT_DEFINE_INPUT_HTML,
                static function (DefineFieldHtmlEvent $event): void {
                    /** @var Matrix $field */
                    $field = $event->sender;
                    $element = $event->element;

                    if (
                        !$element?->id
                        || !Toolkit::getInstance()->blockPresets->isFieldEnabled($field)
                        // Not inside a preset itself: it would paste presets into presets
                        || ($element instanceof Entry && $element->getSection()?->handle === BlockPresetsService::SECTION_HANDLE)
                    ) {
                        return;
                    }

                    // In a field layout the name is the layout's label, "__blank__" when the label is
                    // hidden: then the field's own name
                    $fieldName = $field->name === '__blank__'
                        ? (Craft::$app->getFields()->getFieldById((int)$field->id)?->name ?? $field->name)
                        : $field->name;

                    $event->html .= Island::render('block-presets', [
                        'inputId' => Craft::$app->getView()->namespaceInputId($field->getInputId()),
                        'fieldId' => (int)$field->id,
                        'fieldName' => $fieldName,
                        'siteId' => (int)$element->siteId,
                    ]);
                }
            );
        }
    }
}
